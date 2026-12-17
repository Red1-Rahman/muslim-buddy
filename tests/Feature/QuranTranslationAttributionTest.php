<?php

namespace Tests\Feature;

use App\Models\Surah;
use App\Models\User;
use App\Models\Verse;
use Database\Seeders\VerseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Tests\TestCase;

class QuranTranslationAttributionTest extends TestCase
{
    use RefreshDatabase;

    private function runTranslationImport(): void
    {
        $method = new ReflectionMethod(VerseSeeder::class, 'importEnglishTranslations');
        $method->setAccessible(true);
        $method->invoke(new VerseSeeder, 'https://api.quran.com/api/v4', 85, 50, false, null, null);
    }

    private function fakeTranslationResource(): array
    {
        return [
            'https://api.quran.com/api/v4/resources/translations' => [
                'translations' => [
                    [
                        'id' => 85,
                        'name' => 'M.A.S. Abdel Haleem',
                        'author_name' => 'Abdul Haleem',
                        'language_name' => 'english',
                    ],
                ],
            ],
        ];
    }

    private function fakeHttp(array $stubs): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($stubs);
    }

    public function test_translation_sync_fills_verses_and_records_source_metadata(): void
    {
        Verse::create([
            'surah_number' => 1,
            'verse_number' => 1,
            'arabic_text' => 'test arabic',
        ]);
        Verse::create([
            'surah_number' => 1,
            'verse_number' => 2,
            'arabic_text' => 'test arabic',
        ]);

        $this->fakeHttp($this->fakeTranslationResource() + [
            'https://api.quran.com/api/v4/translations/85/by_chapter/1*' => Http::response([
                'translations' => [
                    ['verse_key' => '1:1', 'text' => '<p>First translation</p>'],
                    ['verse_key' => '1:2', 'text' => '<p>Second translation</p>'],
                ],
                'pagination' => ['total_pages' => 1, 'next_page' => null],
            ]),
        ]);

        $this->runTranslationImport();

        $this->assertDatabaseHas('verses', [
            'surah_number' => 1,
            'verse_number' => 1,
            'translation_english' => 'First translation',
            'translation_source_id' => 85,
            'translation_source_name' => 'M.A.S. Abdel Haleem',
        ]);
        $this->assertDatabaseHas('verses', [
            'surah_number' => 1,
            'verse_number' => 2,
            'translation_english' => 'Second translation',
            'translation_source_id' => 85,
            'translation_source_name' => 'M.A.S. Abdel Haleem',
        ]);
    }

    public function test_translation_sync_continues_with_other_chapters_when_one_chapter_fails(): void
    {
        Verse::create([
            'surah_number' => 1,
            'verse_number' => 1,
            'arabic_text' => 'test arabic',
        ]);
        Verse::create([
            'surah_number' => 2,
            'verse_number' => 1,
            'arabic_text' => 'test arabic',
        ]);

        $this->fakeHttp($this->fakeTranslationResource() + [
            'https://api.quran.com/api/v4/translations/85/by_chapter/1*' => Http::response([], 404),
            'https://api.quran.com/api/v4/translations/85/by_chapter/2*' => Http::response([
                'translations' => [
                    ['verse_key' => '2:1', 'text' => 'Second chapter translation'],
                ],
                'pagination' => ['total_pages' => 1, 'next_page' => null],
            ]),
        ]);

        $this->runTranslationImport();

        $this->assertDatabaseHas('verses', [
            'surah_number' => 1,
            'verse_number' => 1,
            'translation_english' => null,
            'translation_source_name' => null,
        ]);
        $this->assertDatabaseHas('verses', [
            'surah_number' => 2,
            'verse_number' => 1,
            'translation_english' => 'Second chapter translation',
            'translation_source_id' => 85,
            'translation_source_name' => 'M.A.S. Abdel Haleem',
        ]);
    }

    public function test_quran_views_show_recorded_translator_and_quran_foundation_attribution(): void
    {
        Surah::create([
            'surah_number' => 1,
            'name_arabic' => 'test',
            'name_english' => 'Al-Fatiha',
            'name_transliteration' => 'Al-Fatiha',
            'total_verses' => 2,
            'revelation_type' => 'Meccan',
        ]);
        Verse::create([
            'surah_number' => 1,
            'verse_number' => 1,
            'arabic_text' => 'test arabic',
            'translation_english' => 'First translation',
            'translation_source_id' => 85,
            'translation_source_name' => 'M.A.S. Abdel Haleem',
        ]);
        Verse::create([
            'surah_number' => 1,
            'verse_number' => 2,
            'arabic_text' => 'test arabic',
            'translation_english' => 'Unattributed translation',
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/quran/surah/1')
            ->assertOk()
            ->assertSee('Translation by M.A.S. Abdel Haleem:')
            ->assertSee('Translation (attribution not recorded):')
            ->assertSee('Quran data provided by Quran Foundation');
    }
}
