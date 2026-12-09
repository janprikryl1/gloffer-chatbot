<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Chat;

/**
 * The static prompt carries cache_control; the date goes into a separate block
 * after the breakpoint so it never invalidates the cached prefix.
 */
final class PromptBuilder
{
    private string $promptFile;

    public function __construct(string $promptFile)
    {
        $this->promptFile = $promptFile;
    }

    public function staticPrompt(): string
    {
        return is_readable($this->promptFile) ? trim((string) file_get_contents($this->promptFile)) : '';
    }

    /** @return list<array<string, mixed>> */
    public function systemBlocks(\DateTimeInterface $now): array
    {
        return [
            ['type' => 'text', 'text' => $this->staticPrompt(), 'cache_control' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => 'Dnešní datum: ' . $now->format('j. n. Y') . '.'],
        ];
    }
}
