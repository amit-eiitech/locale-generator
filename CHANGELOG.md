# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.3.0] - 2026-05-03

### Added
- **Google Translate V2 Support**: Added simple API key authentication for Google Translate, removing the strict dependency on the Google Cloud SDK.
- **Batch Translation**: API calls are now chunked (default 20 strings per request) to significantly improve speed and reduce API payload limits.
- **Dry-Run Mode**: Added `--dry-run` flag to preview translations in the console without writing to JSON files.
- **Cleanup Mode**: Added `--cleanup` flag to intelligently scan all Blade files and remove obsolete keys from JSON files.
- **Expanded Extraction**: The command now safely extracts strings from `trans()`, `@lang()`, and `trans_choice()` in addition to `__()`.
- **API Rate Limit Handling**: Added exponential backoff retry logic to automatically handle rate limits or temporary network failures.
- **Configuration Options**: Added `api_limit.chunk_size` and `api_limit.sleep_duration` to `config/locale-generator.php`.
- **Development Tooling**: Added `require-dev` dependencies (PHPUnit, Larastan, Testbench, Pint) to establish a testing foundation.

### Changed
- **Lighter Footprint**: Moved `google/cloud-translate` from `require` to `suggest` to make the package zero-dependency for DeepL or Google V2 users.
- **Smart Merging**: Improved console output to actively warn users about obsolete keys if the `--cleanup` flag is not used.
- **Packagist SEO**: Updated `composer.json` with relevant keywords to improve discoverability.

## [1.2.0] - Previous Release

### Added
- Added dynamic source locale support.
- The source language for translations is now configurable via `source_locale` config.
- The package automatically uses the application’s default locale as the source language.
