<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

use Comparyo\AiChat\Catalog\CatalogException;

final class ToolRegistry
{
    /** @var array<string, ChatTool> */
    private array $tools = [];
    /** @var callable(string, string): void|null */
    private $onError;

    /**
     * @param iterable<ChatTool> $tools in a fixed order: the tool list is part of the cached prompt prefix
     * @param callable(string, string): void|null $onError
     */
    public function __construct(iterable $tools, ?callable $onError = null)
    {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
        $this->onError = $onError;
    }

    public function get(string $name): ?ChatTool
    {
        return $this->tools[$name] ?? null;
    }

    /** @return list<ChatTool> */
    public function all(): array
    {
        return array_values($this->tools);
    }

    /** @return array<string, mixed> */
    public static function schemaFor(ChatTool $tool): array
    {
        $schema = $tool->inputSchema();
        $schema['additionalProperties'] = false;
        if (($schema['properties'] ?? []) === []) {
            $schema['properties'] = new \stdClass();
        }
        return $schema;
    }

    /** @return list<array<string, mixed>> */
    public function apiDefinitions(): array
    {
        $definitions = [];
        foreach ($this->tools as $tool) {
            $definitions[] = [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'input_schema' => self::schemaFor($tool),
                // With eager streaming the API does not validate the input; InputValidator does.
                'eager_input_streaming' => true,
            ];
        }
        return $definitions;
    }

    /**
     * Never throws: failures become an error result the model can read and explain.
     *
     * @param mixed $input
     * @return array{content: string, is_error: bool, result: array<string, mixed>, duration_ms: int}
     */
    public function execute(string $name, $input): array
    {
        $started = microtime(true);
        $tool = $this->tools[$name] ?? null;
        try {
            if ($tool === null) {
                throw new ToolInputException("Nástroj \"$name\" neexistuje.");
            }
            if (!is_array($input)) {
                throw new ToolInputException('Vstup nástroje musí být objekt.');
            }
            $result = $tool->execute(InputValidator::validate($input, $tool->inputSchema()));
            return self::outcome($result, false, $started);
        } catch (ToolInputException $e) {
            return self::outcome(['error' => $e->getMessage()], true, $started);
        } catch (CatalogException $e) {
            $this->reportError($name, $e->getMessage());
            return self::outcome(['error' => $e->messageForModel()], true, $started);
        } catch (\Throwable $e) {
            $this->reportError($name, sprintf('%s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
            return self::outcome(['error' => 'Nástroj selhal kvůli interní chybě.'], true, $started);
        }
    }

    private function reportError(string $tool, string $message): void
    {
        if ($this->onError !== null) {
            ($this->onError)("tool $tool", $message);
        }
    }

    /**
     * @param array<string, mixed> $result
     * @return array{content: string, is_error: bool, result: array<string, mixed>, duration_ms: int}
     */
    private static function outcome(array $result, bool $isError, float $started): array
    {
        return [
            'content' => (string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'is_error' => $isError,
            'result' => $result,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    }
}
