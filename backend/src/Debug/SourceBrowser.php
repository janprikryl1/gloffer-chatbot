<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Debug;

/**
 * Source files shown on the developer page. A fixed whitelist only: the client
 * picks a file by its listed name, never sends a path, so nothing outside the
 * list (.env above all) can ever be read.
 */
final class SourceBrowser
{
    private const FIXED = [
        'src/Catalog/PdoCatalogRepository.php',
        'src/Chat/ChatService.php',
        'src/Claude/CurlClaudeClient.php',
        'src/Tools/InputValidator.php',
        'prompts/system_prompt.md',
    ];

    private string $backendDir;

    public function __construct(string $backendDir)
    {
        $this->backendDir = rtrim($backendDir, '/\\');
    }

    /** @return list<string> */
    public function files(): array
    {
        $files = [];
        foreach (glob($this->backendDir . '/src/Tools/*.php') ?: [] as $path) {
            $files[] = 'src/Tools/' . basename($path);
        }
        foreach (self::FIXED as $file) {
            if (!in_array($file, $files, true) && is_file($this->backendDir . '/' . $file)) {
                $files[] = $file;
            }
        }
        sort($files);
        return $files;
    }

    /** @return array{file: string, language: string, lines: int, content: string}|null */
    public function read(string $file): ?array
    {
        if (!in_array($file, $this->files(), true)) {
            return null;
        }
        $content = (string) file_get_contents($this->backendDir . '/' . $file);
        return [
            'file' => $file,
            'language' => substr($file, -3) === '.md' ? 'markdown' : 'php',
            'lines' => substr_count($content, "\n") + 1,
            'content' => $content,
        ];
    }
}
