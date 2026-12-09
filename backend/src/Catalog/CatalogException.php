<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Catalog;

final class CatalogException extends \RuntimeException
{
    public const UNAVAILABLE = 'unavailable';
    public const TIMEOUT = 'timeout';

    private string $kind;

    public function __construct(string $kind, string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->kind = $kind;
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function messageForModel(): string
    {
        if ($this->kind === self::TIMEOUT) {
            return 'Dotaz do katalogu trval déle než 5 s a byl přerušen. Zkus užší podkategorii (list_categories) nebo konkrétnější slova.';
        }
        return 'Katalog produktů je teď nedostupný (databáze neodpovídá). Řekni zákazníkovi, ať to zkusí později.';
    }
}
