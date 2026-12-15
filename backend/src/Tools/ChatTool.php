<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

interface ChatTool
{
    public function name(): string;

    public function description(): string;

    /** @return array<string, mixed> */
    public function inputSchema(): array;

    public function statusLabel(): string;

    /**
     * @param array<string, mixed> $input already validated against inputSchema()
     * @return array<string, mixed>
     */
    public function execute(array $input): array;
}
