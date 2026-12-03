# Laravel Scorecard

Security, performance and reliability scores for your Laravel app, with a README badge and a fix plan your AI agent can act on.

> Work in progress. Not released yet.

## Requirements

- PHP 8.1+
- Laravel 9, 10, 11, 12 or 13

## Install

```bash
composer require --dev jtargosz/laravel-scorecard
php artisan scorecard
```

## Development

Tests run in Docker, no local PHP needed:

```bash
docker compose build
docker compose run --rm -T php81 composer update --prefer-lowest --with "orchestra/testbench:^7.0" -W
docker compose run --rm -T php81 vendor/bin/phpunit

docker compose run --rm -T php86 composer update -W
docker compose run --rm -T php86 vendor/bin/phpunit
docker compose run --rm -T php86 vendor/bin/testbench scorecard
```

## License

MIT
