# command-injection

**Shell commands escape their arguments**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | high | always, also in package mode | medium |

## Why it matters

A command string is run by the shell. A value pasted into it unescaped can add its own commands, for example "; rm -rf /", and run them on your server.

## How to fix it

1. Pass the command as an array, which skips the shell: `Process::run(['convert', $path, 'out.png'])`.
2. Or escape every value: `exec('convert '.escapeshellarg($path).' out.png')`.

## Check the fix

```bash
php artisan scorecard --only=command-injection
```

## Known false positives

- A value that the code checks against a fixed list, or that comes only from config, before it goes into the command.

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore command-injection: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore command-injection: <reason> --}}`.
- Whole files: add `['check' => 'command-injection', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'command-injection'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
