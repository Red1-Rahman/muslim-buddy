<?php

namespace Database\Seeders;

use App\Models\Surah;
use App\Models\Verse;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;

class VerseSeeder extends Seeder
{
    /**
     * Seed the verses table from Quran Foundation API.
     */
    public function run(): void
    {
        // Ensure no stale Laravel config cache affects these env reads
        $defaultBaseUrl = 'https://api.quran.com/api/v4';
        $baseUrl = rtrim((string) env('QURAN_API_BASE_URL', $defaultBaseUrl), '/');
        $script = env('QURAN_API_SCRIPT', 'uthmani');
        $perPage = max(1, min((int) env('QURAN_API_PER_PAGE', 50), 50));
        $maxPages = (int) env('QURAN_API_MAX_PAGES', 0);
        $translationResourceId = (int) env('QURAN_API_TRANSLATION_RESOURCE_ID', 85);
        $translationPerPage = max(1, min((int) env('QURAN_API_TRANSLATION_PER_PAGE', 50), 50));
        $fetchTransliteration = filter_var(env('QURAN_API_FETCH_TRANSLITERATION', true), FILTER_VALIDATE_BOOL);

        $clientId = env('QURAN_API_CLIENT_ID');
        $authToken = (string) env('QURAN_API_AUTH_TOKEN', '');
        $authTokenIsJwt = $authToken !== '' && substr_count($authToken, '.') >= 2;

        $publicHost = str_contains(strtolower($baseUrl), 'api.quran.com');

        if (! $publicHost && ! $authTokenIsJwt) {
            $this->command?->warn('QURAN_API_BASE_URL requires a JWT. Falling back to api.quran.com for seeding.');
            $baseUrl = $defaultBaseUrl;
            $publicHost = true;
        }

        $useAuthHeaders = ! $publicHost
            && ! empty($clientId)
            && $authTokenIsJwt;

        $this->command?->info('Auth mode: '.($useAuthHeaders ? 'authenticated' : 'public (no headers)'));

        if (! $useAuthHeaders) {
            $this->command?->warn('Quran API credentials missing/partial. Attempting unauthenticated request.');
        }

        $scriptField = 'text_'.$script;
        $page = 1;
        $totalPages = 1;
        $imported = 0;
        $revelationMap = Surah::query()
            ->pluck('revelation_type', 'surah_number')
            ->all();

        $this->command?->info("Importing Quran verses from API using script: {$script}");

        do {
            $request = Http::acceptJson()
                ->retry(3, 500, null, false)
                ->timeout(45);

            if ($useAuthHeaders) {
                $request = $request->withHeaders([
                    'x-client-id' => $clientId,
                    'x-auth-token' => $authToken,
                ]);
            }

            $response = $request->get("{$baseUrl}/quran/verses/{$script}", [
                'page' => $page,
                'per_page' => $perPage,
            ]);

            if (! $response->successful()) {
                $status = $response->status();
                $this->command?->error("Failed fetching page {$page} (HTTP {$status}).");
                break;
            }

            $payload = $response->json();
            $apiVerses = data_get($payload, 'verses', []);

            if (! is_array($apiVerses) || empty($apiVerses)) {
                $this->command?->warn("No verses returned on page {$page}. Stopping import.");
                break;
            }

            $now = Carbon::now();
            $rows = [];

            foreach ($apiVerses as $item) {
                $surahNumber = (int) data_get($item, 'chapter_id');
                $verseNumber = (int) data_get($item, 'verse_number');

                if (($surahNumber < 1 || $verseNumber < 1) && ! empty(data_get($item, 'verse_key'))) {
                    [$surahFromKey, $verseFromKey] = array_pad(explode(':', (string) data_get($item, 'verse_key'), 2), 2, null);
                    $surahNumber = (int) $surahFromKey;
                    $verseNumber = (int) $verseFromKey;
                }

                if ($surahNumber < 1 || $verseNumber < 1) {
                    continue;
                }

                $arabicText = (string) (data_get($item, $scriptField) ?: data_get($item, 'text_uthmani') ?: data_get($item, 'text_imlaei') ?: '');

                if ($arabicText === '') {
                    continue;
                }

                $rows[] = [
                    'surah_number' => $surahNumber,
                    'verse_number' => $verseNumber,
                    'arabic_text' => $arabicText,
                    'transliteration' => null,
                    'translation_english' => null,
                    'translation_bengali' => null,
                    'juz' => (int) data_get($item, 'juz_number') ?: null,
                    'page' => (int) data_get($item, 'page_number') ?: null,
                    'revelation_type' => $revelationMap[$surahNumber] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($rows)) {
                foreach ($rows as $row) {
                    Verse::updateOrCreate(
                        ['surah_number' => $row['surah_number'], 'verse_number' => $row['verse_number']],
                        $row
                    );
                }

                $imported += count($rows);

                // Verify persistence
                $actualCount = Verse::count();
                $this->command?->info("Verses in DB after page {$page}: {$actualCount}");
            }

            $totalPages = (int) data_get($payload, 'pagination.total_pages', 1);
            $this->command?->info("Imported page {$page}/{$totalPages} (running total: {$imported})");

            $page++;
        } while ($page <= $totalPages && ($maxPages <= 0 || $page <= $maxPages));

        $this->command?->info("Verse import complete. Total processed verses: {$imported}");

        $finalCount = Verse::count();
        $this->command?->info("FINAL: {$finalCount} verses in database");

        if ($finalCount === 0) {
            $this->command?->error('ERROR: No verses persisted to database!');
        }

        $translationUpdated = $this->importEnglishTranslations(
            $baseUrl,
            $translationResourceId,
            $translationPerPage,
            $useAuthHeaders,
            $clientId,
            $authToken
        );

        $this->command?->info("English translation sync complete. Total verses updated: {$translationUpdated}");

        if (! $fetchTransliteration) {
            $this->command?->warn('Skipping transliteration sync (QURAN_API_FETCH_TRANSLITERATION=false).');

            return;
        }

        $transliterationUpdated = $this->importVerseTransliterations(
            $baseUrl,
            $useAuthHeaders,
            $clientId,
            $authToken
        );
        $this->command?->info("Transliteration sync complete. Total verses updated: {$transliterationUpdated}");
    }

    private function importVerseTransliterations(
        string $baseUrl,
        bool $useAuthHeaders,
        ?string $clientId,
        ?string $authToken
    ): int {
        $this->command?->info('Importing verse transliterations (word-by-word)...');

        $updated = 0;

        for ($chapter = 1; $chapter <= 114; $chapter++) {
            $page = 1;

            while (true) {
                try {
                    $request = Http::acceptJson()
                        ->retry(2, 300)
                        ->timeout(30);

                    if ($useAuthHeaders) {
                        $request = $request->withHeaders([
                            'x-client-id' => $clientId,
                            'x-auth-token' => $authToken,
                        ]);
                    }

                    $response = $request->get("{$baseUrl}/verses/by_chapter/{$chapter}", [
                        'words' => 'true',
                        'word_fields' => 'transliteration',
                        'per_page' => 50,
                        'page' => $page,
                    ]);
                } catch (\Throwable $e) {
                    $this->command?->warn("Transliteration fetch failed for chapter {$chapter}, page {$page}: {$e->getMessage()}");
                    break;
                }

                if (! $response->successful()) {
                    $this->command?->warn("Transliteration request failed for chapter {$chapter}, page {$page} (HTTP {$response->status()}).");
                    break;
                }

                $payload = $response->json();
                $verses = data_get($payload, 'verses', []);

                if (! is_array($verses) || empty($verses)) {
                    break;
                }

                foreach ($verses as $verse) {
                    $verseKey = (string) data_get($verse, 'verse_key', '');

                    if ($verseKey === '' || ! str_contains($verseKey, ':')) {
                        continue;
                    }

                    [$chapterPart, $versePart] = array_pad(explode(':', $verseKey, 2), 2, null);
                    $chapterId = (int) $chapterPart;
                    $verseNum = (int) $versePart;

                    if ($chapterId < 1 || $verseNum < 1) {
                        continue;
                    }

                    $words = data_get($verse, 'words', []);

                    if (! is_array($words) || empty($words)) {
                        continue;
                    }

                    $wordTransliterations = [];

                    foreach ($words as $word) {
                        $wordText = $this->extractWordTransliteration($word);

                        if ($wordText !== '') {
                            $wordTransliterations[] = $wordText;
                        }
                    }

                    $transliterationText = trim(preg_replace('/\s+/', ' ', implode(' ', $wordTransliterations)));

                    if ($transliterationText === '') {
                        continue;
                    }

                    $affected = Verse::whereRaw('surah_number = ?', [$chapterId])
                        ->whereRaw('"verse_number" = '.(int) $verseNum)
                        ->update([
                            'transliteration' => $transliterationText,
                            'updated_at' => Carbon::now(),
                        ]);

                    $updated += $affected;
                }

                $nextPage = data_get($payload, 'pagination.next_page');

                if (empty($nextPage)) {
                    break;
                }

                $page = (int) $nextPage;
            }

            $this->command?->info("Transliterations synced for chapter {$chapter}/114");
        }

        return $updated;
    }

    private function extractWordTransliteration(array $word): string
    {
        $transliteration = data_get($word, 'transliteration');

        if (is_string($transliteration)) {
            $text = trim($transliteration);

            return strtolower($text) === 'english' ? '' : $text;
        }

        if (is_array($transliteration)) {
            $text = data_get($transliteration, 'text');

            if (is_string($text)) {
                $value = trim($text);

                return strtolower($value) === 'english' ? '' : $value;
            }
        }

        return '';
    }

    private function importEnglishTranslations(
        string $baseUrl,
        int $resourceId,
        int $perPage,
        bool $useAuthHeaders,
        ?string $clientId,
        ?string $authToken
    ): int {
        $resource = $this->fetchTranslationResource($baseUrl, $resourceId, $useAuthHeaders, $clientId, $authToken);
        $sourceId = (int) $resource['id'];
        $sourceName = (string) $resource['name'];

        $this->command?->info("Importing English translations (resource_id: {$sourceId}, translator: {$sourceName})");

        $updated = 0;
        $pendingChapters = [];

        for ($chapter = 1; $chapter <= 114; $chapter++) {
            if (Verse::where('surah_number', $chapter)->count() === 0) {
                continue;
            }

            if ($this->missingTranslationCount($chapter, $sourceId, $sourceName) === 0) {
                $this->command?->info("Translations already complete for chapter {$chapter}/114");

                continue;
            }

            $pendingChapters[] = $chapter;
        }

        for ($attempt = 1; $attempt <= 3 && ! empty($pendingChapters); $attempt++) {
            if ($attempt > 1) {
                $this->command?->warn('Retrying incomplete translation chapters (attempt '.$attempt.'/3): '.implode(', ', $pendingChapters));
                sleep(2);
            }

            $stillPending = [];

            foreach ($pendingChapters as $chapter) {
                [$chapterUpdated, $complete] = $this->importEnglishTranslationChapter(
                    $chapter,
                    $baseUrl,
                    $sourceId,
                    $sourceName,
                    $perPage,
                    $useAuthHeaders,
                    $clientId,
                    $authToken
                );

                $updated += $chapterUpdated;

                if ($complete) {
                    $this->command?->info("Translations synced for chapter {$chapter}/114");
                } else {
                    $stillPending[] = $chapter;
                }
            }

            $pendingChapters = $stillPending;
        }

        if (! empty($pendingChapters)) {
            $this->command?->error('Translation sync incomplete for chapters: '.implode(', ', $pendingChapters));
        }

        $remaining = Verse::whereRaw(
            '"translation_english" IS NULL OR "translation_english" = \'\''
            .' OR "translation_source_id" IS NULL OR "translation_source_id" != '.$sourceId
            .' OR "translation_source_name" IS NULL OR "translation_source_name" != '.$this->sqlString($sourceName)
        )->count();

        if ($remaining > 0) {
            $this->command?->warn("Remaining verses without complete translation attribution: {$remaining}");
        }

        return $updated;
    }

    private function fetchTranslationResource(
        string $baseUrl,
        int $resourceId,
        bool $useAuthHeaders,
        ?string $clientId,
        ?string $authToken
    ): array {
        try {
            $request = Http::acceptJson()
                ->retry(4, 500)
                ->timeout(30);

            if ($useAuthHeaders) {
                $request = $request->withHeaders([
                    'x-client-id' => $clientId,
                    'x-auth-token' => $authToken,
                ]);
            }

            $response = $request->get("{$baseUrl}/resources/translations");
        } catch (\Throwable $e) {
            throw new \RuntimeException('Unable to fetch translation resource metadata: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            throw new \RuntimeException("Unable to fetch translation resource metadata (HTTP {$response->status()}).");
        }

        $translations = data_get($response->json(), 'translations', []);

        if (! is_array($translations)) {
            throw new \RuntimeException('Translation resource metadata response is invalid.');
        }

        foreach ($translations as $translation) {
            if ((int) data_get($translation, 'id') !== $resourceId) {
                continue;
            }

            $name = trim((string) data_get($translation, 'name', ''));

            if ($name === '') {
                $name = trim((string) data_get($translation, 'author_name', ''));
            }

            if ($name === '') {
                throw new \RuntimeException("Translation resource {$resourceId} has no translator name.");
            }

            return [
                'id' => $resourceId,
                'name' => $name,
            ];
        }

        throw new \RuntimeException("Translation resource {$resourceId} was not found.");
    }

    private function missingTranslationCount(int $chapter, int $sourceId, string $sourceName): int
    {
        return Verse::where('surah_number', $chapter)
            ->whereRaw(
                '("translation_english" IS NULL OR "translation_english" = \'\''
                .' OR "translation_source_id" IS NULL OR "translation_source_id" != '.(int) $sourceId
                .' OR "translation_source_name" IS NULL OR "translation_source_name" != '.$this->sqlString($sourceName)
                .')'
            )
            ->count();
    }

    private function importEnglishTranslationChapter(
        int $chapter,
        string $baseUrl,
        int $sourceId,
        string $sourceName,
        int $perPage,
        bool $useAuthHeaders,
        ?string $clientId,
        ?string $authToken
    ): array {
        $updated = 0;
        $page = 1;
        $totalPages = 1;

        $chapterVerseNumbers = Verse::query()
            ->where('surah_number', $chapter)
            ->orderBy('verse_number')
            ->pluck('verse_number')
            ->values()
            ->all();

        do {
            try {
                $request = Http::acceptJson()
                    ->retry(4, 500)
                    ->timeout(45);

                if ($useAuthHeaders) {
                    $request = $request->withHeaders([
                        'x-client-id' => $clientId,
                        'x-auth-token' => $authToken,
                    ]);
                }

                $response = $request->get("{$baseUrl}/translations/{$sourceId}/by_chapter/{$chapter}", [
                    'page' => $page,
                    'per_page' => $perPage,
                ]);
            } catch (\Throwable $e) {
                $this->command?->warn("Translation fetch failed for chapter {$chapter}, page {$page}: {$e->getMessage()}");

                return [$updated, false];
            }

            if (! $response->successful()) {
                $this->command?->warn("Translation request failed for chapter {$chapter}, page {$page} (HTTP {$response->status()}).");

                return [$updated, false];
            }

            $payload = $response->json();
            $translations = data_get($payload, 'translations', []);

            if (! is_array($translations)) {
                return [$updated, false];
            }

            foreach ($translations as $index => $item) {
                $verseKey = (string) data_get($item, 'verse_key');

                $surahNumber = $chapter;
                $verseNumber = null;

                if ($verseKey !== '' && str_contains($verseKey, ':')) {
                    [$surahPart, $versePart] = array_pad(explode(':', $verseKey, 2), 2, null);
                    $surahNumber = (int) $surahPart;
                    $verseNumber = (int) $versePart;
                }

                $globalIndex = (($page - 1) * $perPage) + $index;

                if (($verseNumber === null || $verseNumber < 1) && isset($chapterVerseNumbers[$globalIndex])) {
                    $verseNumber = (int) $chapterVerseNumbers[$globalIndex];
                }

                if ($surahNumber < 1 || $verseNumber < 1) {
                    continue;
                }

                $text = (string) data_get($item, 'text', '');
                $translationText = trim(strip_tags($text));

                if ($translationText === '') {
                    continue;
                }

                $affected = Verse::query()
                    ->where('surah_number', $surahNumber)
                    ->whereRaw('"verse_number" = '.(int) $verseNumber)
                    ->update([
                        'translation_english' => $translationText,
                        'translation_source_id' => $sourceId,
                        'translation_source_name' => $sourceName,
                        'updated_at' => Carbon::now(),
                    ]);

                $updated += $affected;
            }

            $totalPages = max(1, (int) data_get($payload, 'pagination.total_pages', 1));
            $page++;
        } while ($page <= $totalPages);

        return [$updated, $this->missingTranslationCount($chapter, $sourceId, $sourceName) === 0];
    }

    private function sqlString(string $value): string
    {
        if (str_contains($value, "\0")) {
            throw new \InvalidArgumentException('NUL byte in SQL literal');
        }

        return "'".str_replace("'", "''", $value)."'";
    }
}
