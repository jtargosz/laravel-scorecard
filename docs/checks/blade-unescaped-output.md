# blade-unescaped-output

**Blade escapes the values it prints**

| Category | Severity | Runs | Precision |
|---|---|---|---|
| Security | medium | always, also in package mode | medium |

## Why it matters

{!! !!} prints a value without escaping. If it holds anything a user typed, such as a name or a comment, a script tag in it runs in the browser of everyone who opens the page (XSS). Views published from packages into resources/views/vendor are not checked, because they print pre-rendered HTML on purpose; review your own changes to them by hand.

## How to fix it

1. Print the value with {{ }}, which escapes it.
2. For data passed to JavaScript, use `{{ Js::from($data) }}` or `@json($data)` instead of `{!! json_encode($data) !!}`.
3. If the value must be HTML, clean it in the view with mews/purifier (`{!! clean($html) !!}`) or stevebauman/purify (`{!! Purify::clean($html) !!}`). The check accepts both when the package is installed. HTML cleaned before it was saved stays reported until someone on the team silences it with a scorecard-ignore comment that says how it is cleaned.
4. For HTML that your own helper builds from trusted values, the team can add a pattern for that helper to blade_safe_expressions in config/scorecard.php, for example `markdown(*)`. A pattern covers one variable or call; the rest of the expression around it is still checked.

## Check the fix

```bash
php artisan scorecard --only=blade-unescaped-output
```

## Known false positives

- HTML that the app cleans with a sanitizer before saving it, or with a sanitizer other than mews/purifier and stevebauman/purify.
- A translation parameter that is safe in a way the check cannot see, such as the result of your own helper: __('Posted by :user', ['user' => profile_link($user)]). Parameters made with e(), route(), __() or fixed strings are accepted.
- The terms and privacy pages of Laravel Jetstream, which print Markdown from resources/markdown with {!! $terms !!} and {!! $policy !!}. Add both to blade_safe_expressions.
- HTML built by your own helpers or components from trusted values. Add such expressions to blade_safe_expressions.

## Silence it

Fix the cause when you can. When the team accepts the issue:

- One line of code: add `// scorecard-ignore blade-unescaped-output: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore blade-unescaped-output: <reason> --}}`.
- Whole files: add `['check' => 'blade-unescaped-output', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.
- The whole check: add `'blade-unescaped-output'` to `disabled` in `config/scorecard.php`.
- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.

[All checks](README.md)
