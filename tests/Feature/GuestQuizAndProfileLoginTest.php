<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestQuizAndProfileLoginTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_guest_can_access_dashboard_level_and_complete_quiz_without_login(): void
    {
        $this->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Halo, Selamat Belajar!')
            ->assertSee('Mulai Belajar')
            ->assertSee('Mulai Kuis')
            ->assertSee('aria-label="Masuk ke Akun"', false);

        $this->get(route('levels.show', 1))
            ->assertStatus(200)
            ->assertSee('Mulai Kuis');

        $this->get(route('levels.quiz', 1))
            ->assertStatus(200)
            ->assertSee('Kuis Level 1');

        $this->post(route('levels.quiz.submit', 1))
            ->assertRedirect(route('levels.result', 1));

        $this->get(route('levels.result', 1))
            ->assertStatus(200)
            ->assertSee('+50 XP');

        $this->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('50 XP');
    }

    public function test_guest_can_view_leaderboard_and_certificate_without_errors(): void
    {
        $this->post(route('levels.quiz.submit', 1));

        $this->get(route('leaderboard'))
            ->assertStatus(200)
            ->assertSee('Siswa Pintar')
            ->assertSee('50 XP');

        $this->get(route('certificate'))
            ->assertStatus(200)
            ->assertSee('Siswa Pintar')
            ->assertSee('50');
    }

    public function test_guest_clicking_profile_route_is_redirected_to_login_and_progress_persists_after_login(): void
    {
        $user = User::factory()->create([
            'name' => 'Siswa Pintar',
            'email' => 'siswa@example.com',
        ]);

        // Kerjakan kuis sebagai tamu terlebih dahulu
        $this->post(route('levels.quiz.submit', 1));

        // Mengakses profil saat belum login diarahkan ke halaman login
        $this->get(route('profile'))
            ->assertRedirect(route('login'));

        // Login mengembalikan ke intended URL (/profile) sambil menjaga progres kuis
        $this->post('/login')
            ->assertRedirect(route('profile'));

        $this->assertAuthenticatedAs($user);

        $this->get(route('profile'))
            ->assertStatus(200)
            ->assertSee('Siswa Pintar')
            ->assertSee('50 XP');

        // Saat sudah login, welcome & dashboard menampilkan menu profil (bukan link login)
        $this->get(route('welcome'))
            ->assertStatus(200)
            ->assertSee('Buka Dashboard')
            ->assertSee('Profil Saya')
            ->assertDontSee('aria-label="Masuk ke Akun"', false);

        // Logout kembali ke kondisi tamu
        $this->post(route('logout'))
            ->assertRedirect(route('welcome'));

        $this->assertGuest();
    }

    public function test_guest_can_complete_all_levels_and_reach_top_leaderboard_and_login_directly_to_dashboard(): void
    {
        $user = User::factory()->create([
            'name' => 'Siswa Pintar',
            'email' => 'siswa@example.com',
        ]);

        // Selesaikan seluruh level 1 sampai 5 tanpa login
        foreach (range(1, 5) as $levelId) {
            $this->post(route('levels.quiz.submit', $levelId))
                ->assertRedirect(route('levels.result', $levelId));
        }

        // Leaderboard menempatkan tamu di posisi #1 (500 XP) tanpa error
        $this->get(route('leaderboard'))
            ->assertStatus(200)
            ->assertSee('500 XP')
            ->assertSee('(kamu)');

        // Sertifikat dapat dibuka tanpa login
        $this->get(route('certificate'))
            ->assertStatus(200)
            ->assertSee('500');

        // Login langsung dari halaman /login (dipicu dari ikon profil) menuju dashboard & mempertahankan progres
        $this->get(route('login'))
            ->assertStatus(200)
            ->assertSee('Lanjut belajar');

        $this->post('/login')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        // Mengakses /login saat sudah masuk dialihkan ke dashboard
        $this->get(route('login'))
            ->assertRedirect(route('dashboard'));

        // Dropdown profil menampilkan Sertifikat Saya setelah 5 level selesai
        $this->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('500 XP')
            ->assertSee('Sertifikat Saya');
    }
}
