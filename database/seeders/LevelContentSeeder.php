<?php

namespace Database\Seeders;

use App\Models\Badge;
use App\Models\Level;
use App\Models\Material;
use App\Models\Quiz;
use App\Models\QuizOption;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LevelContentSeeder extends Seeder
{
    /**
     * Pemetaan tipe_soal JSON ke question_type Blade/Controller.
     */
    protected const QUESTION_TYPE_MAP = [
        'pilihan_ganda' => 'mc',
        'terjemahan' => 'translation',
        'susun_kalimat' => 'arrange',
        'isi_rumpang' => 'fill_blank',
        'identifikasi_kata_krama' => 'identify',
        'identifikasi_tingkatan' => 'identify',
        'dialog_rumpang' => 'dialogue',
        'identifikasi_kesalahan' => 'error_find',
    ];

    /**
     * Seed master level, badge default, serta konten JSON per level secara idempotent.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedMasterLevelsAndBadges();

            // Daftar file JSON per level; mudah ditambah untuk Level 2–5 nanti
            $contentFiles = [
                database_path('data/level1_ngoko_lugu_revisi.json'),
                // database_path('data/level2_ngoko_alus.json'),
                // database_path('data/level3_krama_lugu.json'),
                // database_path('data/level4_krama_alus.json'),
                // database_path('data/level5_evaluasi.json'),
            ];

            foreach ($contentFiles as $filePath) {
                if (is_file($filePath)) {
                    $this->seedLevelFromJson($filePath);
                }
            }
        });
    }

    protected function seedMasterLevelsAndBadges(): void
    {
        $masterLevels = [
            [
                'level_number' => 1,
                'slug' => 'ngoko-lugu',
                'name' => 'Ngoko Lugu',
                'description' => 'Bahasa informal setara yang digunakan antara teman sebaya yang akrab, adik, atau orang yang lebih muda dalam suasana santai.',
                'xp_reward' => 50,
                'passing_score' => 75,
                'badge_name' => 'Wasis Ngoko Lugu',
                'badge_description' => 'Menyelesaikan Level 1 (Ngoko Lugu) dengan skor minimal 75%.',
            ],
            [
                'level_number' => 2,
                'slug' => 'ngoko-alus',
                'name' => 'Ngoko Alus',
                'description' => 'Ragam ngoko dengan sisipan krama inggil atau krama andhap untuk menunjukkan rasa hormat ringan.',
                'xp_reward' => 75,
                'passing_score' => 75,
                'badge_name' => 'Mahir Ngoko Alus',
                'badge_description' => 'Menyelesaikan Level 2 (Ngoko Alus) dengan skor minimal 75%.',
            ],
            [
                'level_number' => 3,
                'slug' => 'krama-lugu',
                'name' => 'Krama Lugu',
                'description' => 'Ragam formal dasar untuk berbicara sopan kepada lawan tutur yang belum akrab atau situasi umum.',
                'xp_reward' => 100,
                'passing_score' => 75,
                'badge_name' => 'Pemula Krama',
                'badge_description' => 'Menyelesaikan Level 3 (Krama Lugu) dengan skor minimal 75%.',
            ],
            [
                'level_number' => 4,
                'slug' => 'krama-alus',
                'name' => 'Krama Alus',
                'description' => 'Ragam formal tertinggi untuk menghormati orang tua, guru, sesepuh, atau tokoh masyarakat.',
                'xp_reward' => 125,
                'passing_score' => 75,
                'badge_name' => 'Mahir Krama Alus',
                'badge_description' => 'Menyelesaikan Level 4 (Krama Alus) dengan skor minimal 75%.',
            ],
            [
                'level_number' => 5,
                'slug' => 'evaluasi-komprehensif',
                'name' => 'Evaluasi Komprehensif',
                'description' => 'Ujian komprehensif seluruh tingkatan unggah-ungguh bahasa Jawa.',
                'xp_reward' => 150,
                'passing_score' => 75,
                'badge_name' => 'Pakar Unggah-Ungguh',
                'badge_description' => 'Menyelesaikan Level 5 (Evaluasi Komprehensif) dengan skor minimal 75%.',
            ],
        ];

        foreach ($masterLevels as $item) {
            $level = Level::updateOrCreate(
                ['level_number' => $item['level_number']],
                [
                    'slug' => $item['slug'],
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'xp_reward' => $item['xp_reward'],
                    'passing_score' => $item['passing_score'],
                ]
            );

            Badge::updateOrCreate(
                ['level_id' => $level->id],
                [
                    'name' => $item['badge_name'],
                    'description' => $item['badge_description'],
                ]
            );
        }
    }

    protected function seedLevelFromJson(string $filePath): void
    {
        $raw = file_get_contents($filePath);
        $data = json_decode($raw ?: '', true);

        if (!is_array($data) || empty($data['level'])) {
            return;
        }

        $levelData = $data['level'];
        $levelNumber = (int) ($levelData['urutan'] ?? $levelData['id_level']);
        $validationStatus = $levelData['status'] ?? 'draft';

        $level = Level::updateOrCreate(
            ['level_number' => $levelNumber],
            [
                'slug' => $levelData['slug'],
                'name' => $levelData['nama'],
                'description' => $levelData['deskripsi'],
                'xp_reward' => (int) ($levelData['xp_maksimal'] ?? 50),
                'passing_score' => (int) ($levelData['ambang_lulus_persen'] ?? 75),
            ]
        );

        if (!empty($levelData['badge'])) {
            Badge::updateOrCreate(
                ['level_id' => $level->id],
                [
                    'name' => $levelData['badge']['nama'],
                    'description' => $levelData['badge']['deskripsi'] ?? null,
                ]
            );
        }

        // 1. Materi konsep
        foreach ($data['materi'] ?? [] as $idx => $materi) {
            $sortOrder = (int) ($materi['urutan'] ?? ($idx + 1));

            Material::updateOrCreate(
                [
                    'level_id' => $level->id,
                    'type' => 'konsep',
                    'sort_order' => $sortOrder,
                ],
                [
                    'title' => $materi['judul'],
                    'content' => $materi['isi'],
                    'scenario' => null,
                    'meta' => null,
                    'validation_status' => $validationStatus,
                ]
            );
        }

        // 2. Ringkasan kosakata (1 entri ringkasan per level)
        $kosakataList = $data['kosakata'] ?? [];
        if (!empty($kosakataList)) {
            $vocabLines = collect($kosakataList)->map(function (array $item): string {
                $parts = [
                    'Ngoko: ' . ($item['ngoko'] ?? '-'),
                    'Krama: ' . ($item['krama'] ?? '-'),
                ];

                if (!empty($item['krama_inggil'])) {
                    $parts[] = 'Krama Inggil: ' . $item['krama_inggil'];
                }

                if (!empty($item['krama_andhap'])) {
                    $parts[] = 'Krama Andhap: ' . $item['krama_andhap'];
                }

                return '• ' . ucfirst((string) ($item['arti'] ?? '-')) . ' — ' . implode(' | ', $parts);
            })->implode("\n");

            Material::updateOrCreate(
                [
                    'level_id' => $level->id,
                    'type' => 'kosakata',
                    'sort_order' => 100,
                ],
                [
                    'title' => 'Ringkasan Kosakata ' . $level->name,
                    'content' => $vocabLines,
                    'scenario' => null,
                    'meta' => $kosakataList,
                    'validation_status' => $validationStatus,
                ]
            );
        }

        // 3. Skenario dialog
        foreach ($data['skenario_dialog'] ?? [] as $idx => $dialog) {
            $contextLines = [trim((string) ($dialog['konteks_situasi'] ?? ''))];
            if (!empty($dialog['penutur']) || !empty($dialog['lawan_tutur'])) {
                $contextLines[] = 'Penutur: ' . ($dialog['penutur'] ?? '-') . ' · Lawan tutur: ' . ($dialog['lawan_tutur'] ?? '-');
            }

            $dialogLines = collect($dialog['dialog'] ?? [])
                ->sortBy('urutan')
                ->map(function (array $line): string {
                    $speaker = $line['nama'] ?? 'Penutur';
                    $utterance = $line['ujaran'] ?? '';
                    $translation = $line['terjemahan_id'] ?? '';

                    return $translation !== ''
                        ? "{$speaker}: \"{$utterance}\"\n(Artinya: {$translation})"
                        : "{$speaker}: \"{$utterance}\"";
                })
                ->implode("\n\n");

            Material::updateOrCreate(
                [
                    'level_id' => $level->id,
                    'type' => 'dialog',
                    'sort_order' => 200 + $idx + 1,
                ],
                [
                    'title' => $dialog['judul'],
                    'content' => implode("\n", array_filter($contextLines)),
                    'scenario' => $dialogLines,
                    'meta' => $dialog,
                    'validation_status' => $validationStatus,
                ]
            );
        }

        // 4. Soal kuis
        foreach ($data['soal'] ?? [] as $soal) {
            $rawType = $soal['tipe_soal'] ?? 'pilihan_ganda';
            $questionType = self::QUESTION_TYPE_MAP[$rawType] ?? 'mc';
            $distractorMeta = $soal['pola_kesalahan_distractor'] ?? null;

            $correctAnswers = $this->extractCorrectAnswers($questionType, $soal);

            $quiz = Quiz::updateOrCreate(
                ['question_code' => $soal['id_soal']],
                [
                    'level_id' => $level->id,
                    'question_type' => $questionType,
                    'context_situation' => $soal['konteks_situasi'] ?? null,
                    'question_text' => $soal['pertanyaan'],
                    'xp_reward' => (int) ($soal['xp'] ?? ($levelData['xp_per_soal'] ?? 5)),
                    'correct_answers' => $correctAnswers,
                    'feedback_explanation' => $soal['penjelasan_feedback'] ?? null,
                    'distractor_meta' => $distractorMeta,
                    'validation_status' => $validationStatus,
                ]
            );

            $this->syncQuizOptions($quiz, $questionType, $soal, is_array($distractorMeta) ? $distractorMeta : []);
        }
    }

    protected function extractCorrectAnswers(string $questionType, array $soal): array
    {
        if ($questionType === 'arrange') {
            $candidates = [];

            if (!empty($soal['kunci_jawaban'])) {
                $candidates[] = $soal['kunci_jawaban'];
            }

            foreach ($soal['jawaban_alternatif'] ?? [] as $alt) {
                $candidates[] = $alt;
            }

            return collect($candidates)
                ->map(function ($item): string {
                    $joined = is_array($item) ? implode(' ', $item) : (string) $item;
                    return $this->normalizeText($joined);
                })
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        if (in_array($questionType, ['fill_blank', 'dialogue'], true)) {
            $candidates = [];

            if (isset($soal['kunci_jawaban'])) {
                if (is_array($soal['kunci_jawaban'])) {
                    $candidates = array_merge($candidates, $soal['kunci_jawaban']);
                } else {
                    $candidates[] = $soal['kunci_jawaban'];
                }
            }

            foreach ($soal['jawaban_alternatif'] ?? [] as $alt) {
                $candidates[] = is_array($alt) ? implode(' ', $alt) : $alt;
            }

            return collect($candidates)
                ->map(fn ($item) => $this->normalizeText((string) $item))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        // mc, translation, identify, error_find
        $key = $soal['kunci_jawaban'] ?? null;
        if (is_array($key)) {
            return array_values(array_map('strval', $key));
        }

        return $key !== null ? [(string) $key] : [];
    }

    protected function syncQuizOptions(Quiz $quiz, string $questionType, array $soal, array $distractorMeta): void
    {
        $options = $soal['opsi_jawaban'] ?? [];

        if ($questionType === 'arrange') {
            foreach ($options as $idx => $word) {
                $text = is_array($word) ? ($word['teks'] ?? '') : (string) $word;
                QuizOption::updateOrCreate(
                    [
                        'quiz_id' => $quiz->id,
                        'sort_order' => $idx + 1,
                    ],
                    [
                        'option_key' => null,
                        'option_text' => $text,
                        'is_correct' => false,
                        'distractor_pattern' => null,
                    ]
                );
            }

            QuizOption::where('quiz_id', $quiz->id)
                ->where('sort_order', '>', count($options))
                ->delete();

            return;
        }

        if (in_array($questionType, ['mc', 'translation', 'identify', 'error_find'], true)) {
            $correctKey = (string) ($soal['kunci_jawaban'] ?? '');

            foreach ($options as $idx => $option) {
                $optionKey = isset($option['id']) ? (string) $option['id'] : null;
                $optionText = (string) ($option['teks'] ?? '');
                $isCorrect = $optionKey !== null && $optionKey === $correctKey;

                QuizOption::updateOrCreate(
                    [
                        'quiz_id' => $quiz->id,
                        'sort_order' => $idx + 1,
                    ],
                    [
                        'option_key' => $optionKey,
                        'option_text' => $optionText,
                        'is_correct' => $isCorrect,
                        'distractor_pattern' => $optionKey !== null ? ($distractorMeta[$optionKey] ?? null) : null,
                    ]
                );
            }

            QuizOption::where('quiz_id', $quiz->id)
                ->where('sort_order', '>', count($options))
                ->delete();

            return;
        }

        // fill_blank / dialogue tidak memakai opsi pilihan
        QuizOption::where('quiz_id', $quiz->id)->delete();
    }

    protected function normalizeText(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        return preg_replace('/\s+/u', ' ', $lower) ?? '';
    }
}
