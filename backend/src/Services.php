<?php

declare(strict_types=1);

namespace Comparyo\AiChat;

use Comparyo\AiChat\Catalog\CatalogConnection;
use Comparyo\AiChat\Catalog\CatalogRepository;
use Comparyo\AiChat\Catalog\CatalogService;
use Comparyo\AiChat\Catalog\PdoCatalogRepository;
use Comparyo\AiChat\Chat\ChatService;
use Comparyo\AiChat\Chat\PromptBuilder;
use Comparyo\AiChat\Claude\ClaudeClient;
use Comparyo\AiChat\Claude\CurlClaudeClient;
use Comparyo\AiChat\Debug\ModelCatalog;
use Comparyo\AiChat\Debug\ModelTester;
use Comparyo\AiChat\Debug\SourceBrowser;
use Comparyo\AiChat\Mcp\McpServer;
use Comparyo\AiChat\Store\CacheStore;
use Comparyo\AiChat\Store\ConversationStore;
use Comparyo\AiChat\Store\Database;
use Comparyo\AiChat\Store\ErrorLog;
use Comparyo\AiChat\Store\McpLogStore;
use Comparyo\AiChat\Store\SettingsStore;
use Comparyo\AiChat\Tools\CompareProducts;
use Comparyo\AiChat\Tools\GetCategoryFilters;
use Comparyo\AiChat\Tools\GetProduct;
use Comparyo\AiChat\Tools\ListCategories;
use Comparyo\AiChat\Tools\SearchProducts;
use Comparyo\AiChat\Tools\ToolRegistry;
use PDO;

final class Services
{
    public SettingsStore $settings;
    public ConversationStore $conversations;
    public McpLogStore $mcpLog;
    public ErrorLog $errors;
    public CatalogService $catalog;
    public ToolRegistry $tools;
    public ChatService $chat;
    public ClaudeClient $claude;
    public ModelTester $modelTester;
    public ?ModelCatalog $models;
    public SourceBrowser $sources;
    public McpServer $mcp;
    public Http\Auth $auth;
    public bool $apiKeyConfigured;
    /** @var callable(): void|null throws when the catalog database is unreachable */
    public $pingCatalog;
    /** @var array<string, string> */
    public array $dbInfo;

    public static function production(Config $config): self
    {
        $client = new CurlClaudeClient($config->apiKey());
        $connection = new CatalogConnection($config->dbDsn(), $config->get('DB_USER'), $config->get('DB_PASSWORD'));
        $services = self::build(
            Database::open($config->sqlitePath()),
            new PdoCatalogRepository($connection),
            $client,
            $config->promptDir() . '/system_prompt.md',
            $config->backendDir(),
            $config->appPassword()
        );
        $services->models = new ModelCatalog($client);
        $services->apiKeyConfigured = $config->apiKey() !== '';
        $services->pingCatalog = static function () use ($connection, $config): void {
            if (!$config->dbConfigured()) {
                throw new \RuntimeException('DB_HOST, DB_NAME nebo DB_USER není v .env nastaveno.');
            }
            $connection->ping();
        };
        $services->dbInfo = ['host' => $config->get('DB_HOST'), 'port' => $config->get('DB_PORT'), 'name' => $config->get('DB_NAME')];
        return $services;
    }

    public static function build(PDO $sqlite, CatalogRepository $repository, ClaudeClient $claude, string $promptFile, string $backendDir, string $appPassword = ''): self
    {
        $services = new self();
        $services->auth = new Http\Auth($appPassword, $sqlite);
        $services->settings = new SettingsStore($sqlite);
        $services->conversations = new ConversationStore($sqlite);
        $services->mcpLog = new McpLogStore($sqlite);
        $services->errors = new ErrorLog($sqlite);
        $services->catalog = new CatalogService($repository, new CacheStore($sqlite));
        $errors = $services->errors;
        $services->tools = new ToolRegistry(self::tools($services->catalog), static function (string $source, string $message) use ($errors): void {
            $errors->record($source, $message);
        });
        $services->claude = $claude;
        $services->chat = new ChatService($claude, $services->tools, new PromptBuilder($promptFile));
        $services->modelTester = new ModelTester($claude, $services->chat);
        $services->models = null;
        $services->sources = new SourceBrowser($backendDir);
        $services->mcp = new McpServer($services->tools, $services->mcpLog);
        $services->apiKeyConfigured = true;
        $services->pingCatalog = null;
        $services->dbInfo = [];
        return $services;
    }

    /**
     * New tools go to the end: the order is part of the cached prompt prefix.
     *
     * @return list<Tools\ChatTool>
     */
    public static function tools(CatalogService $catalog): array
    {
        return [
            new ListCategories($catalog),
            new GetCategoryFilters($catalog),
            new SearchProducts($catalog),
            new GetProduct($catalog),
            new CompareProducts($catalog),
        ];
    }
}
