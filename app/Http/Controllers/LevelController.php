<?php

namespace App\Http\Controllers;

use App\Models\Level;
use App\Services\LearningProgressService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LevelController extends Controller
{
    public function __construct(
        protected LearningProgressService $progressService
    ) {}

    public function show(Level $level): View
    {
        $userProgress = $this->progressService->getProgressForLevel($level, auth()->user());
        $this->ensureUnlocked($userProgress);

        $materials = $level->materials()->orderBy('sort_order')->get();

        return view('levels.show', [
            'level' => $level,
            'userProgress' => $userProgress,
            'materials' => $materials,
        ]);
    }

    public function quiz(Level $level): View
    {
        $userProgress = $this->progressService->getProgressForLevel($level, auth()->user());
        $this->ensureUnlocked($userProgress);

        $quizzes = $level->quizzes()->with('options')->orderBy('id')->get();

        return view('levels.quiz', [
            'level' => $level,
            'quizzes' => $quizzes,
        ]);
    }

    public function submit(Request $request, Level $level): RedirectResponse
    {
        $userProgress = $this->progressService->getProgressForLevel($level, auth()->user());
        $this->ensureUnlocked($userProgress);

        $quizzes = $level->quizzes()->with('options')->orderBy('id')->get();
        $answers = $request->input('answers', []);
        $reviewItems = [];
        $correctCount = 0;

        foreach ($quizzes as $quiz) {
            $rawAnswer = $answers[$quiz->id] ?? null;

            if (in_array($quiz->question_type, ['mc', 'translation', 'identify', 'error_find'], true)) {
                $selectedOption = ($rawAnswer !== null && $rawAnswer !== '')
                    ? $quiz->options->firstWhere('id', (int) $rawAnswer)
                    : null;

                $isCorrect = $selectedOption ? (bool) $selectedOption->is_correct : false;
                $userAnswerText = $selectedOption ? $selectedOption->option_text : 'Belum dijawab';

                $correctOption = $quiz->options->firstWhere('is_correct', true);
                $correctAnswerText = $correctOption
                    ? $correctOption->option_text
                    : implode(' / ', $quiz->correct_answers ?? []);
            } else {
                $normalizedUser = $this->normalizeAnswer((string) ($rawAnswer ?? ''));
                $expectedAnswers = collect($quiz->correct_answers ?? [])
                    ->map(fn ($item) => $this->normalizeAnswer((string) $item))
                    ->filter()
                    ->values()
                    ->all();

                $isCorrect = $normalizedUser !== '' && in_array($normalizedUser, $expectedAnswers, true);
                $trimmedUser = trim((string) ($rawAnswer ?? ''));
                $userAnswerText = $trimmedUser !== '' ? $trimmedUser : 'Belum dijawab';
                $correctAnswerText = (string) (collect($quiz->correct_answers ?? [])->first() ?? '-');
            }

            if ($isCorrect) {
                $correctCount++;
            }

            $reviewItems[] = [
                'question_code' => $quiz->question_code,
                'question_type' => $quiz->question_type,
                'context_situation' => $quiz->context_situation,
                'question_text' => $quiz->question_text,
                'user_answer' => $userAnswerText,
                'correct_answer' => $correctAnswerText,
                'is_correct' => $isCorrect,
                'feedback_explanation' => $quiz->feedback_explanation,
            ];
        }

        $totalQuestions = $quizzes->count();
        $score = $totalQuestions > 0 ? (int) round(($correctCount / $totalQuestions) * 100) : 0;
        $passed = $score >= $level->passing_score;

        $xpEarned = $this->progressService->recordQuizAttempt($level, $score, $passed, auth()->user());

        session()->flash('quiz_result_' . $level->id, [
            'score' => $score,
            'passed' => $passed,
            'xp_earned' => $xpEarned,
            'review_items' => $reviewItems,
        ]);

        return redirect()->route('levels.result', $level->id);
    }

    public function result(Level $level): View
    {
        $userProgress = $this->progressService->getProgressForLevel($level, auth()->user());
        $this->ensureUnlocked($userProgress);

        $flashResult = session('quiz_result_' . $level->id);

        $score = $flashResult['score'] ?? ($userProgress->score ?? 0);
        $passed = $flashResult['passed'] ?? (($userProgress->status ?? 'locked') === 'completed');
        $xpEarned = $flashResult['xp_earned'] ?? ($userProgress->xp_earned ?? 0);
        $reviewItems = $flashResult['review_items'] ?? [];

        $nextLevel = Level::where('level_number', $level->level_number + 1)->first();
        $badge = $level->badge;

        return view('levels.result', [
            'level' => $level,
            'passed' => $passed,
            'score' => $score,
            'xpEarned' => $xpEarned,
            'nextLevel' => $nextLevel,
            'badge' => $badge,
            'reviewItems' => $reviewItems,
        ]);
    }

    protected function ensureUnlocked(object $userProgress): void
    {
        if (($userProgress->status ?? 'locked') === 'locked') {
            abort(403, 'Level ini masih terkunci. Selesaikan level sebelumnya terlebih dahulu.');
        }
    }

    protected function normalizeAnswer(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        return preg_replace('/\s+/u', ' ', $lower) ?? '';
    }
}
