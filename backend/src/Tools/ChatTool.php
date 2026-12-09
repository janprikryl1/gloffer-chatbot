<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

/**
 * A tool shared by the chat and the MCP server. Tools only read the catalog
 * and return an explicit whitelist of fields, never whole rows.
 */
interface ChatTool
{
    public function name(): string;

    /** The model decides mainly from this: when to use the tool, what it returns and what data is missing. */
    public function description(): string;

    /**
     * Supported JSON Schema subset is the one InputValidator enforces; unknown properties are always rejected.
     *
     * @return array<string, mixed>
     */
    public function inputSchema(): array;

    public function statusLabel(): string;

    /**
     * @param array<string, mixed> $input already validated against inputSchema()
     * @return array<string, mixed>
     */
    public function execute(array $input): array;
}
