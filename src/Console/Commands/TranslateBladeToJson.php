<?php

namespace Eii\LocaleGenerator\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Google\Cloud\Translate\V3\Client\TranslationServiceClient;
use Google\Cloud\Translate\V3\TranslateTextRequest;
use Illuminate\Support\Facades\Http;

class TranslateBladeToJson extends Command
{
    protected $signature = 'lang:extract 
                           {file : Blade file (e.g., welcome, mail.notification)} 
                           {--locales= : Comma-separated list of locales (e.g., ja,es,de)} 
                           {--translate= : Translation provider (google,deepl)}
                           {--dry-run : Perform a dry run without saving to files}
                           {--cleanup : Remove obsolete translations from JSON files}';

    protected $description = 'Extract translation strings (__, trans, @lang, etc.) from a Blade file and auto-translate to JSON language files';

    public function handle()
    {
        $fileInput = $this->argument('file');
        $filePath = config('locale-generator.views_path') . '/' . str_replace('.', '/', $fileInput) . '.blade.php';
        $locales = explode(',', $this->option('locales') ?? '');
        $provider = $this->option('translate') ?? 'google';
        $isDryRun = $this->option('dry-run');
        $isCleanup = $this->option('cleanup');

        if (!File::exists($filePath)) {
            $this->error("Blade file not found: {$fileInput}");
            return 1;
        }

        $contents = File::get($filePath);
        preg_match_all('/(?:__|trans|@lang|trans_choice)\(\s*([\'"])(.+?)\1/', $contents, $matches);
        $strings = array_unique($matches[2]);

        $this->info("Found " . count($strings) . " strings in {$fileInput}");

        $langPath = resource_path('lang');
        if (!$isDryRun && !File::exists($langPath)) {
            File::makeDirectory($langPath, 0755, true);
            $this->info("Created lang directory at: {$langPath}");
        } elseif ($isDryRun && !File::exists($langPath)) {
            $this->info("[DRY RUN] Would create lang directory at: {$langPath}");
        }

        foreach ($locales as $locale) {
            $jsonPath = "{$langPath}/{$locale}.json";
            $translations = File::exists($jsonPath) ? json_decode(File::get($jsonPath), true) : [];

            $missingStrings = [];
            foreach ($strings as $string) {
                if (!isset($translations[$string])) {
                    $missingStrings[] = $string;
                }
            }

            if (!empty($missingStrings)) {
                $chunkSize = config('locale-generator.api_limit.chunk_size', 20);
                $sleepDuration = config('locale-generator.api_limit.sleep_duration', 1);
                $chunks = array_chunk($missingStrings, $chunkSize);

                foreach ($chunks as $chunkIndex => $chunk) {
                    $translatedChunk = $this->translateBatch($chunk, $locale, $provider, $isDryRun);
                    
                    foreach ($translatedChunk as $original => $translated) {
                        $translations[$original] = $translated;
                    }

                    if ($chunkIndex < count($chunks) - 1 && $sleepDuration > 0) {
                        sleep($sleepDuration);
                    }
                }
            }

            $allProjectStrings = $this->getAllBladeStrings();
            $obsoleteKeys = array_diff(array_keys($translations), $allProjectStrings);

            if (count($obsoleteKeys) > 0) {
                if ($isCleanup) {
                    foreach ($obsoleteKeys as $obsKey) {
                        unset($translations[$obsKey]);
                        if ($isDryRun) {
                            $this->line("<comment>[DRY RUN]</comment> Removed obsolete key: '{$obsKey}' from {$locale}.json");
                        }
                    }
                    $this->info("Cleaned up " . count($obsoleteKeys) . " obsolete keys from {$locale}.json");
                } else {
                    $this->warn("{$locale}.json contains " . count($obsoleteKeys) . " obsolete keys no longer found in your views. Run with --cleanup to remove them.");
                }
            }

            if (!$isDryRun) {
                File::put($jsonPath, json_encode($translations, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $this->info("Updated lang/{$locale}.json");
            } else {
                $this->info("[DRY RUN] Would update lang/{$locale}.json with " . count($translations) . " total strings.");
            }
        }

        return 0;
    }

    protected function getAllBladeStrings(): array
    {
        $viewsPath = config('locale-generator.views_path');
        if (!File::exists($viewsPath)) return [];

        $strings = [];
        $files = File::allFiles($viewsPath);
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                $contents = File::get($file->getPathname());
                preg_match_all('/(?:__|trans|@lang|trans_choice)\(\s*([\'"])(.+?)\1/', $contents, $matches);
                if (!empty($matches[2])) {
                    $strings = array_merge($strings, $matches[2]);
                }
            }
        }
        return array_unique($strings);
    }

    protected function translateBatch(array $texts, string $targetLocale, string $provider, bool $isDryRun = false): array
    {
        $sourceLocale = config('locale-generator.source_locale', 'en');
        $results = [];
        $maxRetries = 3;

        if ($provider === 'google') {
            $apiKey = config('locale-generator.google_translate.api_key');

            if ($apiKey) {
                // Use Google Translate V2 (Basic REST API)
                for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                    try {
                        $response = Http::post('https://translation.googleapis.com/language/translate/v2?key=' . $apiKey, [
                            'q' => $texts,
                            'target' => $targetLocale,
                            'source' => $sourceLocale,
                            'format' => 'text',
                        ])->throw()->json();

                        foreach ($texts as $index => $text) {
                            $translated = $response['data']['translations'][$index]['translatedText'] ?? $text;
                            $translated = html_entity_decode($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            $results[$text] = $translated;
                            if ($isDryRun) {
                                $this->line("<comment>[DRY RUN]</comment> {$targetLocale}: '{$text}' => '{$translated}'");
                            }
                        }
                        return $results;
                    } catch (\Exception $e) {
                        if ($attempt === $maxRetries) {
                            $this->error("Google V2 Translation failed for chunk: " . $e->getMessage());
                            foreach ($texts as $text) { $results[$text] = $text; }
                            return $results;
                        }
                        $this->warn("Google V2 Translation rate limit/error. Retrying in " . ($attempt * 2) . "s...");
                        sleep($attempt * 2);
                    }
                }
            } else {
                // Use Google Translate V3 (Advanced SDK)
                if (!class_exists(TranslationServiceClient::class)) {
                    $this->error('Google Cloud Translate SDK is not installed. Please run: composer require google/cloud-translate');
                    foreach ($texts as $text) { $results[$text] = $text; }
                    return $results;
                }

                try {
                    $keyFilePath = config('locale-generator.google_translate.key_file');
                    if (!$keyFilePath || !file_exists($keyFilePath)) {
                        throw new \Exception('Google Translate service account key file not found');
                    }

                    $client = new TranslationServiceClient([
                        'credentials' => $keyFilePath,
                    ]);

                    $request = (new TranslateTextRequest())
                        ->setContents($texts)
                        ->setTargetLanguageCode($targetLocale)
                        ->setSourceLanguageCode($sourceLocale)
                        ->setParent(
                            $client::locationName(
                                config('locale-generator.google_translate.project_id'),
                                'global'
                            )
                        );

                    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                        try {
                            $response = $client->translateText($request);
                            $apiTranslations = $response->getTranslations();

                            foreach ($texts as $index => $text) {
                                $translated = $apiTranslations[$index]->getTranslatedText() ?? $text;
                                $results[$text] = $translated;
                                if ($isDryRun) {
                                    $this->line("<comment>[DRY RUN]</comment> {$targetLocale}: '{$text}' => '{$translated}'");
                                }
                            }
                            return $results;
                        } catch (\Exception $e) {
                            if ($attempt === $maxRetries) {
                                $this->error("Google Translation failed for chunk: " . $e->getMessage());
                                foreach ($texts as $text) { $results[$text] = $text; }
                                return $results;
                            }
                            $this->warn("Google Translation rate limit/error. Retrying in " . ($attempt * 2) . "s...");
                            sleep($attempt * 2);
                        }
                    }
                } catch (\Exception $e) {
                    $this->error("Translation setup failed: " . $e->getMessage());
                    foreach ($texts as $text) { $results[$text] = $text; }
                    return $results;
                }
            }
        }

        if ($provider === 'deepl') {
            $apiKey = config('locale-generator.deepl_api_key');
            if (!$apiKey) {
                $this->error('DeepL API key not configured');
                foreach ($texts as $text) { $results[$text] = $text; }
                return $results;
            }

            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                try {
                    $response = Http::withHeaders([
                        'Authorization' => 'DeepL-Auth-Key ' . $apiKey,
                    ])->post('https://api-free.deepl.com/v2/translate', [
                        'text' => $texts,
                        'target_lang' => strtoupper($targetLocale),
                        'source_lang' => strtoupper($sourceLocale),
                    ])->throw()->json();

                    foreach ($texts as $index => $text) {
                        $translated = $response['translations'][$index]['text'] ?? $text;
                        $results[$text] = $translated;
                        if ($isDryRun) {
                            $this->line("<comment>[DRY RUN]</comment> {$targetLocale}: '{$text}' => '{$translated}'");
                        }
                    }
                    return $results;
                } catch (\Exception $e) {
                    if ($attempt === $maxRetries) {
                        $this->error("DeepL Translation failed for chunk: " . $e->getMessage());
                        foreach ($texts as $text) { $results[$text] = $text; }
                        return $results;
                    }
                    $this->warn("DeepL Translation rate limit/error. Retrying in " . ($attempt * 2) . "s...");
                    sleep($attempt * 2);
                }
            }
        }

        // Fallback
        foreach ($texts as $text) {
            $translated = "[{$targetLocale}] $text";
            $results[$text] = $translated;
            if ($isDryRun) {
                $this->line("<comment>[DRY RUN]</comment> {$targetLocale}: '{$text}' => '{$translated}'");
            }
        }
        return $results;
    }
}
