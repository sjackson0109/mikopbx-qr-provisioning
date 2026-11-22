<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\App;

final class Labels
{
    private readonly array $messages;

    public function __construct(string $language)
    {
        // Core also reads Messages/ independently of the module UI.
        $directory = is_dir(__DIR__ . '/UiCatalogs')
            ? __DIR__ . '/UiCatalogs/'
            : dirname(__DIR__) . '/Messages/';
        $english = require $directory . 'en.php';
        $locale = strtolower(strtok($language, '-_') ?: 'en');
        $this->messages = in_array($locale, ['tr', 'ru'], true)
            ? (require $directory . $locale . '.php') + $english
            : $english;
    }

    public function text(string $key): string
    {
        return htmlspecialchars($this->plain($key), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function plain(string $key): string
    {
        return $this->messages[$key] ?? $key;
    }

    public function json(): string
    {
        return json_encode($this->messages, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
