<?php

namespace Jtargosz\Scorecard\Compat;

/**
 * Where a config value comes from: the published config file and line,
 * the env variable that sets it and its line in .env.example.
 * Never holds the value itself.
 */
final class ConfigLocation
{
    public function __construct(
        public readonly string $key,
        public readonly ?string $file = null,
        public readonly ?int $line = null,
        public readonly ?string $env = null,
        public readonly ?int $envExampleLine = null,
    ) {}

    /**
     * For example "config/session.php:170, env SESSION_SECURE_COOKIE (.env.example:30)".
     */
    public function describe(): string
    {
        $where = $this->file !== null && $this->line !== null
            ? $this->file.':'.$this->line
            : 'config '.$this->key;

        if ($this->env !== null) {
            $where .= ', env '.$this->env;

            if ($this->envExampleLine !== null) {
                $where .= ' (.env.example:'.$this->envExampleLine.')';
            }
        }

        return $where;
    }

    /**
     * @return array{key: string, file: string|null, line: int|null, env: string|null, envExampleLine: int|null}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'file' => $this->file,
            'line' => $this->line,
            'env' => $this->env,
            'envExampleLine' => $this->envExampleLine,
        ];
    }
}
