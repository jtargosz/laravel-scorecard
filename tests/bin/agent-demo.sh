#!/bin/sh
# Task 11 demo on a fresh Laravel 12 or 13 skeleton with Laravel Boost:
#   1. boost:install picks up the package guideline and skill
#   2. mcp:start laravel-scorecard answers initialize and lists three tools
#   3. tools/call run_scorecard returns the fix plan as JSON
#
# Usage: sh tests/bin/agent-demo.sh [laravel-major]   (12 or 13)
set -eu

MAJOR="${1:-13}"
PKG="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="${SKELETON_DIR:-/tmp/scorecard-agent-demo-$MAJOR}"

rm -rf "$DIR"
composer create-project "laravel/laravel:^$MAJOR.0" "$DIR" --prefer-dist --no-interaction --no-progress --quiet
cd "$DIR"
composer config repositories.scorecard '{"type": "path", "url": "'"$PKG"'", "options": {"symlink": true}}'
composer require --dev laravel/boost "jtargosz/laravel-scorecard:*@dev" --no-interaction --no-progress --quiet

# Something to fix.
cat > app/Http/Controllers/ReportController.php <<'PHP'
<?php

namespace App\Http\Controllers;

class ReportController extends Controller
{
    public function __invoke()
    {
        dd(session()->all());
    }
}
PHP

# Without prompts, boost:install takes the agents and third-party packages
# from boost.json, as if the user had picked them in the menu.
cat > boost.json <<'JSON'
{
    "agents": ["claude_code"],
    "packages": ["jtargosz/laravel-scorecard"],
    "guidelines": true
}
JSON

echo "### boost:install --guidelines --skills"
php artisan boost:install --guidelines --skills --no-interaction > /tmp/boost.log 2>&1 || { tail -20 /tmp/boost.log; exit 1; }
tail -5 /tmp/boost.log

echo "### Files that mention the package"
grep -rl --exclude-dir=vendor --exclude-dir=node_modules --exclude-dir=storage --exclude-dir=bootstrap \
    --exclude=composer.json --exclude=composer.lock --exclude=boost.json \
    -e "Laravel Scorecard" -e "laravel-scorecard" . | sort
# Boost writes the guidelines to CLAUDE.md or AGENTS.md, depending on its version.
GUIDE=$(grep -l "php artisan scorecard --format=agent" CLAUDE.md AGENTS.md 2>/dev/null | head -1)
test -n "$GUIDE"
test -f .claude/skills/laravel-scorecard/SKILL.md
echo "guideline in $GUIDE, skill in .claude/skills/laravel-scorecard"
sed -n '/## Laravel Scorecard/,/^## /p' "$GUIDE" | head -3

echo "### MCP: initialize, tools/list, tools/call run_scorecard"
{
    echo '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"demo","version":"1.0"}}}'
    echo '{"jsonrpc":"2.0","method":"notifications/initialized"}'
    echo '{"jsonrpc":"2.0","id":2,"method":"tools/list"}'
    echo '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"run_scorecard","arguments":{"offline":true,"limit":2}}}'
} | timeout 60 php artisan mcp:start laravel-scorecard > /tmp/mcp.jsonl 2>/tmp/mcp.err || true

php -r '
foreach (file("/tmp/mcp.jsonl") as $line) {
    $m = json_decode($line, true);
    if (! is_array($m)) { continue; }
    if (($m["id"] ?? null) === 1) { echo "initialize: ", $m["result"]["serverInfo"]["name"] ?? json_encode($m), PHP_EOL; }
    if (($m["id"] ?? null) === 2) { echo "tools: ", implode(", ", array_column($m["result"]["tools"] ?? [], "name")), PHP_EOL;
        foreach ($m["result"]["tools"] ?? [] as $t) { echo "  ", $t["name"], " readOnly=", var_export($t["annotations"]["readOnlyHint"] ?? null, true), PHP_EOL; } }
    if (($m["id"] ?? null) === 3) {
        $text = $m["result"]["content"][0]["text"] ?? "";
        $data = json_decode($text, true);
        echo "run_scorecard: overall ", $data["scores"]["overall"] ?? "?", ", first fix ", $data["fixes"][0]["check"] ?? "?", " at ", $data["fixes"][0]["issues"][0]["location"] ?? "?", PHP_EOL;
    }
}'
test -s /tmp/mcp.err && { echo "### stderr"; head -5 /tmp/mcp.err; } || true
