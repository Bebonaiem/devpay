<?php

namespace App\Classes\Extension;

use App\Models\Extension as ExtensionModel;

/**
 * Base class for "other" extensions (Paymenter-style).
 *
 * Lives in extensions/Others/{Name}/{Name}.php with a config.json
 * next to it. The ExtensionManager instantiates it with the stored
 * settings + slug, then calls boot() on every request while enabled.
 */
class Extension
{
    protected ?string $extensionSlug = null;

    public function __construct(public array $config = [], ?string $extensionSlug = null)
    {
        $this->extensionSlug = $extensionSlug;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        if ($this->config === [] && $this->extensionSlug) {
            $row = ExtensionModel::query()->where('extension', $this->extensionSlug)->first();
            $this->config = $row?->settings ?? [];
        }

        return $this->config[$key] ?? $default;
    }

    /**
     * Configuration field definitions for this extension.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, array<string, mixed>>
     */
    public function getConfig(array $values = []): array
    {
        return [];
    }

    /** Called when the extension is installed for the first time. */
    public function installed(): void {}

    /** Called when the extension is uninstalled. */
    public function uninstalled(): void {}

    /** Called when the extension files are replaced by an upload. */
    public function upgraded(?string $oldVersion = null): void {}

    /** Called on every request while the extension is enabled. Register routes/listeners here. */
    public function boot(): void {}
}
