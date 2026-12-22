<?php

use App\Http\Controllers\DictionaryController;
use App\Http\Controllers\LevelController;
use App\Models\Badge;
use App\Models\Level;
use App\Models\User;
use App\Services\LearningProgressService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', [DictionaryController::class, 'welcome'])->name('welcome');

// Kamus Kosa Kata (Translator Indonesia - Jawa)
Route::get('/kamus', [DictionaryController::class, 'index'])->name('dictionary.index');
Route::get('/kamus/cari', [DictionaryController::class, 'search'])->name('dictionary.search');

Route::get('/login', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }
    return view('auth.login');
})->name('login');

Route::get('/register', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }
    return view('auth.register');
})->name('register');

Route::get('/dashboard', function (LearningProgressService $progressService) {
    $levels = Level::orderBy('level_number')->get();
    $userProgress = $progressService->getProgressMap(auth()->user());

    $totalXp = $userProgress->sum('xp_earned');
    $completedCount = $userProgress->where('status', 'completed')->count();

    return view('dashboard.index', [
        'totalXp' => $totalXp,
        'completedCount' => $completedCount,
        'levels' => $levels,
        'userProgress' => $userProgress,
    ]);
})->name('dashboard');

Route::post('/login', function (LearningProgressService $progressService) {
    $user = User::find(1) ?? User::first();
    if ($user) {
        Auth::login($user, request()->boolean('remember'));
        $progressService->syncGuestSessionToUser($user);
    }

    return redirect()->intended(route('dashboard'));
});

Route::post('/register', function (LearningProgressService $progressService) {
    $user = User::find(1) ?? User::first();
    if ($user) {
        Auth::login($user);
        session()->forget('userProgress');
        $progressService->ensureInitializedForUser($user);
    }

    return redirect()->route('dashboard');
});

Route::get('/leaderboard', function (LearningProgressService $progressService) {
    $authUser = auth()->user();
    $currentProgress = $progressService->getProgressMap($authUser);
    $currentUserXp = (int) $currentProgress->sum('xp_earned');
    $currentUserCompleted = (int) $currentProgress->where('status', 'completed')->count();
    $currentUserName = $authUser?->name ?? 'Siswa Pintar';

    $dbEntries = User::with('progress')
        ->get()
        ->map(function (User $user) use ($authUser) {
            return (object) [
                'id' => $user->id,
                'name' => $user->name,
                'total_xp' => $user->totalXp(),
                'completed_count' => $user->progress->where('status', 'completed')->count(),
                'is_self' => $authUser ? $user->id === $authUser->id : false,
            ];
        });

    if (!$authUser) {
        $dbEntries->push((object) [
            'id' => 0,
            'name' => $currentUserName,
            'total_xp' => $currentUserXp,
            'completed_count' => $currentUserCompleted,
            'is_self' => true,
        ]);
    }

    // Lengkapi papan peringkat agar Top 3 tetap tampil informatif saat pengguna DB masih sedikit
    $samplePeers = collect([
        (object) ['id' => -1, 'name' => 'Budi Setiawan', 'total_xp' => 450, 'completed_count' => 4, 'is_self' => false],
        (object) ['id' => -2, 'name' => 'Siti Aminah', 'total_xp' => 300, 'completed_count' => 3, 'is_self' => false],
        (object) ['id' => -3, 'name' => 'Joko Widodo', 'total_xp' => 250, 'completed_count' => 2, 'is_self' => false],
    ]);

    $existingNames = $dbEntries->pluck('name')->map(fn ($name) => mb_strtolower($name))->all();
    foreach ($samplePeers as $peer) {
        if (!in_array(mb_strtolower($peer->name), $existingNames, true)) {
            $dbEntries->push($peer);
        }
    }

    $leaderboard = $dbEntries->sortByDesc('total_xp')->values();
    $selfIndex = $leaderboard->search(fn ($entry) => $entry->is_self);
    $currentUserRank = $selfIndex !== false ? $selfIndex + 1 : $leaderboard->count();

    return view('leaderboard.index', [
        'leaderboard' => $leaderboard,
        'currentUserRank' => $currentUserRank,
        'currentUserName' => $currentUserName,
        'currentUserXp' => $currentUserXp,
    ]);
})->name('leaderboard');

Route::get('/profile', function (LearningProgressService $progressService) {
    if (!auth()->check()) {
        return redirect()->guest(route('login'));
    }

    $authUser = auth()->user();
    $levels = Level::orderBy('level_number')->get();
    $progressMap = $progressService->getProgressMap($authUser);

    $totalXp = (int) $progressMap->sum('xp_earned');
    $completedCount = (int) $progressMap->where('status', 'completed')->count();

    $user = (object) [
        'name' => $authUser->name,
        'email' => $authUser->email,
        'created_at' => $authUser->created_at ?? now(),
        'certificate_available' => $authUser->certificate_available,
    ];

    $allBadges = Badge::orderBy('id')->get();
    $earnedBadges = $authUser->badges()->get();

    $progressList = $levels->map(function (Level $level) use ($progressMap) {
        $progress = $progressMap->get($level->id);

        return (object) [
            'status' => $progress->status ?? 'locked',
            'score' => $progress->score ?? null,
            'xp_earned' => $progress->xp_earned ?? 0,
            'attempts' => $progress->attempts ?? 0,
            'level' => $level,
        ];
    });

    return view('profile.index', [
        'user' => $user,
        'totalXp' => $totalXp,
        'completedCount' => $completedCount,
        'allBadges' => $allBadges,
        'earnedBadges' => $earnedBadges,
        'progressList' => $progressList,
    ]);
})->name('profile');

Route::get('/certificate', function () {
    $certificate = auth()->check() ? auth()->user()->certificate : null;

    return view('certificate.show', [
        'certificate' => $certificate,
    ]);
})->name('certificate');

Route::post('/logout', function () {
    Auth::logout();
    session()->flush();
    return redirect()->route('welcome');
})->name('logout');

Route::get('/levels/{level}', [LevelController::class, 'show'])->name('levels.show');
Route::get('/levels/{level}/quiz', [LevelController::class, 'quiz'])->name('levels.quiz');
Route::post('/levels/{level}/quiz', [LevelController::class, 'submit'])->name('levels.quiz.submit');
Route::get('/levels/{level}/result', [LevelController::class, 'result'])->name('levels.result');
