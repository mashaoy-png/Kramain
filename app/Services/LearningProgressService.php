<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Level;
use App\Models\User;
use App\Models\UserProgress;
use Illuminate\Support\Collection;

class LearningProgressService
{
    /**
     * Pastikan Level 1 berstatus unlocked untuk pengguna baru (DB atau session tamu).
     */
    public function getProgressMap(?User $user): Collection
    {
        $levels = Level::orderBy('level_number')->get();

        if ($user) {
            $this->ensureInitializedForUser($user, $levels);

            return UserProgress::where('user_id', $user->id)
                ->get()
                ->keyBy('level_id');
        }

        return $this->getGuestProgressMap($levels);
    }

    public function getProgressForLevel(Level $level, ?User $user): object
    {
        $map = $this->getProgressMap($user);

        return $map->get($level->id) ?? (object) [
            'level_id' => $level->id,
            'status' => $level->level_number === 1 ? 'unlocked' : 'locked',
            'score' => null,
            'xp_earned' => 0,
            'attempts' => 0,
            'completed_at' => null,
        ];
    }

    public function ensureInitializedForUser(User $user, ?Collection $levels = null): void
    {
        $levels ??= Level::orderBy('level_number')->get();
        $firstLevel = $levels->firstWhere('level_number', 1);

        if (!$firstLevel) {
            return;
        }

        UserProgress::firstOrCreate(
            [
                'user_id' => $user->id,
                'level_id' => $firstLevel->id,
            ],
            [
                'status' => 'unlocked',
                'score' => null,
                'xp_earned' => 0,
                'attempts' => 0,
            ]
        );
    }

    /**
     * Catat hasil pengerjaan kuis dengan anti-XP farming (hanya simpan skor & XP tertinggi).
     */
    public function recordQuizAttempt(Level $level, int $score, bool $passed, ?User $user): int
    {
        $attemptXp = $passed ? $level->xp_reward : 0;

        if ($user) {
            $this->ensureInitializedForUser($user);

            $progress = UserProgress::firstOrNew([
                'user_id' => $user->id,
                'level_id' => $level->id,
            ]);

            $wasCompleted = $progress->status === 'completed';
            $bestScore = $progress->score === null ? $score : max((int) $progress->score, $score);
            $bestXp = max((int) $progress->xp_earned, $attemptXp);

            $progress->status = ($passed || $wasCompleted) ? 'completed' : 'unlocked';
            $progress->score = $bestScore;
            $progress->xp_earned = $bestXp;
            $progress->attempts = (int) $progress->attempts + 1;
            if ($passed && $progress->completed_at === null) {
                $progress->completed_at = now();
            }
            $progress->save();

            if ($passed) {
                $this->awardBadgeAndUnlockNext($user, $level, $score);
            }

            return $attemptXp;
        }

        // Fallback session untuk tamu yang mengerjakan kuis tanpa login
        $levels = Level::orderBy('level_number')->get();
        $map = $this->getGuestProgressMap($levels);
        $current = (object) ($map->get($level->id) ?? [
            'level_id' => $level->id,
            'status' => $level->level_number === 1 ? 'unlocked' : 'locked',
            'score' => null,
            'xp_earned' => 0,
            'attempts' => 0,
            'completed_at' => null,
        ]);

        $wasCompleted = ($current->status ?? 'locked') === 'completed';
        $bestScore = $current->score === null ? $score : max((int) $current->score, $score);
        $bestXp = max((int) ($current->xp_earned ?? 0), $attemptXp);

        $current->status = ($passed || $wasCompleted) ? 'completed' : 'unlocked';
        $current->score = $bestScore;
        $current->xp_earned = $bestXp;
        $current->attempts = (int) ($current->attempts ?? 0) + 1;
        if ($passed && empty($current->completed_at)) {
            $current->completed_at = now()->toDateTimeString();
        }
        $map->put($level->id, $current);

        if ($passed) {
            $nextLevel = $levels->firstWhere('level_number', $level->level_number + 1);
            if ($nextLevel) {
                $nextProgress = (object) ($map->get($nextLevel->id) ?? [
                    'level_id' => $nextLevel->id,
                    'status' => 'locked',
                    'score' => null,
                    'xp_earned' => 0,
                    'attempts' => 0,
                    'completed_at' => null,
                ]);
                if (($nextProgress->status ?? 'locked') === 'locked') {
                    $nextProgress->status = 'unlocked';
                }
                $map->put($nextLevel->id, $nextProgress);
            }
        }

        session(['userProgress' => $map->all()]);

        return $attemptXp;
    }

    /**
     * Sinkronkan progres tamu di session ke database saat pengguna login melalui ikon profil.
     */
    public function syncGuestSessionToUser(User $user): void
    {
        $guestProgress = session('userProgress');
        $this->ensureInitializedForUser($user);

        if (!is_array($guestProgress) || empty($guestProgress)) {
            return;
        }

        $levels = Level::with('badge')->orderBy('level_number')->get()->keyBy('id');

        foreach ($guestProgress as $levelId => $entry) {
            $level = $levels->get((int) $levelId);
            if (!$level) {
                continue;
            }

            $entryObj = (object) $entry;
            $guestStatus = $entryObj->status ?? 'locked';
            $guestScore = $entryObj->score ?? null;
            $guestXp = (int) ($entryObj->xp_earned ?? 0);
            $guestAttempts = (int) ($entryObj->attempts ?? 0);

            if ($guestStatus === 'locked' && $guestAttempts === 0) {
                continue;
            }

            $progress = UserProgress::firstOrNew([
                'user_id' => $user->id,
                'level_id' => $level->id,
            ]);

            $statusRank = ['locked' => 0, 'unlocked' => 1, 'completed' => 2];
            $currentRank = $statusRank[$progress->status ?? 'locked'] ?? 0;
            $incomingRank = $statusRank[$guestStatus] ?? 0;

            if ($incomingRank > $currentRank || !$progress->exists) {
                $progress->status = $guestStatus;
            }

            if ($guestScore !== null) {
                $progress->score = $progress->score === null
                    ? (int) $guestScore
                    : max((int) $progress->score, (int) $guestScore);
            }

            $progress->xp_earned = max((int) $progress->xp_earned, $guestXp);
            $progress->attempts = max((int) $progress->attempts, $guestAttempts);

            if ($guestStatus === 'completed' && $progress->completed_at === null) {
                $progress->completed_at = now();
            }

            $progress->save();

            if ($guestStatus === 'completed') {
                $this->awardBadgeAndUnlockNext($user, $level, (int) ($guestScore ?? 100));
            }
        }

        session()->forget('userProgress');
    }

    protected function awardBadgeAndUnlockNext(User $user, Level $level, int $fallbackScore): void
    {
        $badge = $level->badge;
        if ($badge) {
            $user->badges()->syncWithoutDetaching([
                $badge->id => ['awarded_at' => now()],
            ]);
        }

        $nextLevel = Level::where('level_number', $level->level_number + 1)->first();
        if ($nextLevel) {
            $nextProgress = UserProgress::firstOrNew([
                'user_id' => $user->id,
                'level_id' => $nextLevel->id,
            ]);

            if (!$nextProgress->exists || $nextProgress->status === 'locked') {
                $nextProgress->status = 'unlocked';
                $nextProgress->xp_earned = (int) ($nextProgress->xp_earned ?? 0);
                $nextProgress->attempts = (int) ($nextProgress->attempts ?? 0);
                $nextProgress->save();
            }
        }

        if ($level->level_number === 5) {
            $avgScore = UserProgress::where('user_id', $user->id)
                ->whereNotNull('score')
                ->avg('score');

            Certificate::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'certificate_number' => 'KRM-' . now()->format('Y') . '-' . str_pad((string) $user->id, 5, '0', STR_PAD_LEFT),
                    'final_score' => (int) round($avgScore ?? $fallbackScore),
                    'issued_at' => now(),
                ]
            );
        }
    }

    protected function getGuestProgressMap(Collection $levels): Collection
    {
        $sessionData = session('userProgress');
        $map = collect();

        foreach ($levels as $level) {
            $existing = is_array($sessionData) ? ($sessionData[$level->id] ?? null) : null;
            if ($existing) {
                $obj = (object) $existing;
                $obj->level_id = $level->id;
                $map->put($level->id, $obj);
            } else {
                $map->put($level->id, (object) [
                    'level_id' => $level->id,
                    'status' => $level->level_number === 1 ? 'unlocked' : 'locked',
                    'score' => null,
                    'xp_earned' => 0,
                    'attempts' => 0,
                    'completed_at' => null,
                ]);
            }
        }

        session(['userProgress' => $map->all()]);

        return $map;
    }
}
