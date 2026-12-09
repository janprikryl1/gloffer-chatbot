<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Claude;

final class ClaudeApiException extends \RuntimeException
{
    private ?int $status;
    private string $errorType;

    public function __construct(string $message, ?int $status = null, string $errorType = 'api_error', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->status = $status;
        $this->errorType = $errorType;
    }

    public function status(): ?int
    {
        return $this->status;
    }

    public function errorType(): string
    {
        return $this->errorType;
    }

    public function isRetryable(): bool
    {
        if ($this->status === null) {
            return in_array($this->errorType, ['timeout', 'connection_error', 'overloaded_error', 'api_error'], true);
        }
        return in_array($this->status, [408, 409, 429], true) || $this->status >= 500;
    }

    public function userMessage(): string
    {
        if ($this->errorType === 'configuration_error') {
            return 'Chat není nastavený: na serveru chybí ANTHROPIC_API_KEY.';
        }
        if ($this->status === 401 || $this->errorType === 'authentication_error') {
            return 'API klíč pro Claude je neplatný. Zkontrolujte ANTHROPIC_API_KEY v .env.';
        }
        if ($this->status === 429 || $this->errorType === 'rate_limit_error') {
            return 'Asistent je teď přetížený. Zkuste to prosím za chvíli znovu.';
        }
        if ($this->errorType === 'timeout') {
            return 'Odpověď trvala příliš dlouho. Zkuste to prosím znovu.';
        }
        if ($this->errorType === 'overloaded_error' || ($this->status !== null && $this->status >= 500)) {
            return 'Služba Claude je dočasně nedostupná. Zkuste to prosím za chvíli.';
        }
        return 'Omlouváme se, při zpracování dotazu došlo k chybě. Zkuste to prosím znovu.';
    }
}
