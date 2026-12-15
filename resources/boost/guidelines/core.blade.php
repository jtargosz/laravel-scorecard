## Laravel Scorecard

@verbatim
This app uses jtargosz/laravel-scorecard. It scores security, performance and reliability from 0 to 100 and lists what to fix, with the file, the line, the reason and the steps.

- `php artisan scorecard --format=agent` prints a fix plan in Markdown, ordered by how much each fix raises the overall score. Each item ends with a Verify command.
- `php artisan scorecard --only=<check-id>` checks one fix. `--production` adds the checks that only matter on a server, such as debug mode and caches.
- `php artisan scorecard --format=json` gives the same data for tools. Check docs are in `vendor/jtargosz/laravel-scorecard/docs/checks/<check-id>.md`.
- On Laravel 12.41+ with laravel/mcp installed, the `laravel-scorecard` MCP server offers the read-only tools `run_scorecard`, `run_check` and `explain_check`.

Rules when you work on scorecard issues:

- Fix the cause in the code or the config. Do not add `scorecard-ignore` comments, ignore rules, entries in `disabled` or a new baseline unless the user asks for it.
- Never print, log or commit secret values such as APP_KEY, passwords or API tokens. Production values belong in the server environment, not in `.env.example` or config files.
- Suggestions do not change the score. Ask the user before you apply them.
- A check with status "error" is a bug in the package, not in the app. Report it to the user instead of changing code.
@endverbatim
