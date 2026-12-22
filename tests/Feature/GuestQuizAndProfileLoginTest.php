<?php

namespace Tests\Feature;

use App\Models\Level;
use App\Models\Quiz;
use App\Models\User;
use App\Models\UserProgress;
use Database\Seeders\LevelContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestQuizAndProfileLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LevelContentSeeder::class);
    }

    /**
     * Bangun payload jawaban benar untuk semua soal Level 1 (termasuk variasi huruf kapital & spasi ganda untuk arrange).
     */
    protected function buildLevel1CorrectAnswers(int $count = 10): array
    {
        $level1 = Level::where('level_number', 1)->firstOrFail();
        $quizzes = Quiz::with('options')
            ->where('level_id', $level1->id)
            ->orderBy('id')
            ->take($count)
            ->get();

        $answers = [];
        foreach ($quizzes as $quiz) {
            if (in_array($quiz->question_type, ['mc', 'translation', 'identify', 'error_find'], true)) {
                $correctOption = $quiz->options->firstWhere('is_correct', true);
                $answers[$quiz->id] = $correctOption?->id;
            } elseif ($quiz->question_type === 'arrange') {
                // Uji normalisasi huruf besar dan spasi ganda
                $firstAnswer = $quiz->correct_answers[0] ?? '';
                $answers[$quiz->id] = '  ' . mb_strtoupper(str_replace(' ', '   ', $firstAnswer), 'UTF-8') . '  ';
            }
        }

        return $answers;
    }

    public function test_welcome_page_allows_starting_quiz_without_login_and_links_profile_icon_to_login(): void
    {
        $response = $this->get(route('welcome'));

        $response->assertStatus(200);
        $response->assertSee('Mulai Sinau');
        $response->assertSee('Mulai Kuis');
        $response->assertSee(route('dashboard'));
        $response->assertSee('aria-label="Masuk ke Akun"', false);
        $response->assertSee(route('login'));
        $response->assertDontSee('Daftar Gratis');
        $response->assertDontSee('Daftar Sekarang');
    }

    public function test_level1_material_and_quiz_render_real_content_without_draft_labels(): void
    {
        $level1 = Level::where('level_number', 1)->firstOrFail();

        $this->get(route('levels.show', $level1->id))
            ->assertStatus(200)
            ->assertSee('Untuk Siapa? (Kanggo Sapa?)')
            ->assertSee('Ringkasan Kosakata Ngoko Lugu')
            ->assertSee('Jajan ing Kantin')
            ->assertSee('Ran, kowe wis mangan durung?')
            ->assertDontSee('[DRAFT - CEK VALIDATOR]');

        $this->get(route('levels.quiz', $level1->id))
            ->assertStatus(200)
            ->assertSee('Di kantin, kamu bertanya kepada teman akrab apakah ia sudah makan.')
            ->assertSee('Terjemahan')
            ->assertSee('Susun Kalimat')
            ->assertDontSee('[DRAFT - CEK VALIDATOR]');
    }

    public function test_locked_levels_return_403_until_previous_level_is_passed(): void
    {
        $level2 = Level::where('level_number', 2)->firstOrFail();

        $this->get(route('levels.show', $level2->id))->assertStatus(403);
        $this->get(route('levels.quiz', $level2->id))->assertStatus(403);
        $this->post(route('levels.quiz.submit', $level2->id))->assertStatus(403);
        $this->get(route('levels.result', $level2->id))->assertStatus(403);
    }

    public function test_guest_failing_quiz_below_75_gets_no_xp_and_does_not_unlock_next_level(): void
    {
        $level1 = Level::where('level_number', 1)->firstOrFail();
        $level2 = Level::where('level_number', 2)->firstOrFail();

        // Hanya 5 benar dari 10 soal (50% < 75%)
        $answers = $this->buildLevel1CorrectAnswers(5);

        $this->post(route('levels.quiz.submit', $level1->id), ['answers' => $answers])
            ->assertRedirect(route('levels.result', $level1->id));

        $this->get(route('levels.result', $level1->id))
            ->assertStatus(200)
            ->assertSee('50%')
            ->assertSee('Belum lulus')
            ->assertSee('Pembahasan Jawaban');

        $this->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('0 XP');

        // Level 2 tetap terkunci
        $this->get(route('levels.show', $level2->id))->assertStatus(403);
    }

    public function test_guest_passing_level1_unlocks_level2_and_persists_to_db_on_profile_login(): void
    {
        $user = User::factory()->create([
            'name' => 'Siswa Pintar',
            'email' => 'siswa@example.com',
        ]);

        $level1 = Level::where('level_number', 1)->firstOrFail();
        $level2 = Level::where('level_number', 2)->firstOrFail();

        $answers = $this->buildLevel1CorrectAnswers(10);

        $this->post(route('levels.quiz.submit', $level1->id), ['answers' => $answers])
            ->assertRedirect(route('levels.result', $level1->id));

        $this->get(route('levels.result', $level1->id))
            ->assertStatus(200)
            ->assertSee('100%')
            ->assertSee('+50 XP')
            ->assertSee('Wasis Ngoko Lugu')
            ->assertSee('Pembahasan Jawaban');

        // Level 2 sekarang terbuka untuk tamu
        $this->get(route('levels.show', $level2->id))->assertStatus(200);

        // Mengakses profil saat belum login diarahkan ke halaman login
        $this->get(route('profile'))
            ->assertRedirect(route('login'));

        // Login mengembalikan ke /profile dan menyinkronkan progres ke tabel database
        $this->post('/login')
            ->assertRedirect(route('profile'));

        $this->assertAuthenticatedAs($user);

        $this->assertDatabaseHas('user_progress', [
            'user_id' => $user->id,
            'level_id' => $level1->id,
            'status' => 'completed',
            'score' => 100,
            'xp_earned' => 50,
        ]);

        $this->assertDatabaseHas('user_progress', [
            'user_id' => $user->id,
            'level_id' => $level2->id,
            'status' => 'unlocked',
        ]);

        $this->assertDatabaseHas('user_badges', [
            'user_id' => $user->id,
            'badge_id' => $level1->badge->id,
        ]);

        $this->get(route('profile'))
            ->assertStatus(200)
            ->assertSee('Siswa Pintar')
            ->assertSee('50 XP')
            ->assertSee('Wasis Ngoko Lugu');

        $this->get(route('leaderboard'))
            ->assertStatus(200)
            ->assertSee('Siswa Pintar')
            ->assertSee('50 XP');
    }

    public function test_authenticated_user_anti_xp_farming_and_certificate_on_level5(): void
    {
        $user = User::factory()->create([
            'name' => 'Siswa Teladan',
            'email' => 'teladan@example.com',
        ]);

        $this->actingAs($user);

        $level1 = Level::where('level_number', 1)->firstOrFail();

        // Percobaan 1: 8 benar (80% -> lulus, +50 XP)
        $this->post(route('levels.quiz.submit', $level1->id), [
            'answers' => $this->buildLevel1CorrectAnswers(8),
        ])->assertRedirect(route('levels.result', $level1->id));

        // Percobaan 2: 10 benar (100% -> skor naik ke 100, XP tetap 50 tidak menjadi 100)
        $this->post(route('levels.quiz.submit', $level1->id), [
            'answers' => $this->buildLevel1CorrectAnswers(10),
        ])->assertRedirect(route('levels.result', $level1->id));

        // Percobaan 3: gagal (0%) -> skor tertinggi 100, status tetap completed, XP tetap 50
        $this->post(route('levels.quiz.submit', $level1->id), [
            'answers' => [],
        ])->assertRedirect(route('levels.result', $level1->id));

        $progress = UserProgress::where('user_id', $user->id)
            ->where('level_id', $level1->id)
            ->firstOrFail();

        $this->assertSame('completed', $progress->status);
        $this->assertSame(100, $progress->score);
        $this->assertSame(50, $progress->xp_earned);
        $this->assertSame(3, $progress->attempts);
        $this->assertSame(50, $user->fresh()->totalXp());

        // Tambahkan 1 soal sampel pada Level 2..5 agar dapat menguji kelulusan berjenjang & penerbitan sertifikat Level 5
        foreach (range(2, 5) as $num) {
            $lvl = Level::where('level_number', $num)->firstOrFail();
            $sampleQuiz = Quiz::create([
                'level_id' => $lvl->id,
                'question_code' => "SAMPLE-L{$num}",
                'question_type' => 'mc',
                'question_text' => "Soal contoh Level {$num}",
                'xp_reward' => 10,
                'correct_answers' => ['A'],
            ]);
            $correctOpt = $sampleQuiz->options()->create([
                'option_key' => 'A',
                'option_text' => 'Jawaban benar',
                'is_correct' => true,
                'sort_order' => 1,
            ]);

            $this->post(route('levels.quiz.submit', $lvl->id), [
                'answers' => [$sampleQuiz->id => $correctOpt->id],
            ])->assertRedirect(route('levels.result', $lvl->id));
        }

        $this->assertSame(500, $user->fresh()->totalXp());
        $this->assertDatabaseHas('certificates', [
            'user_id' => $user->id,
        ]);

        $this->get(route('certificate'))
            ->assertStatus(200)
            ->assertSee('Siswa Teladan')
            ->assertSee('500');
    }
}
