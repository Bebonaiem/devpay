<?php

namespace App\Traits;

use App\Models\GatewayInstance;
use App\Models\ServerInstance;
use App\Services\GatewayManager;
use App\Services\ServerManager;

/**
 * Per-instance extension configuration (Paymenter-style).
 *
 * Drivers use this trait and set `protected string $cfgKind` to
 * 'gateway' or 'server'. When the manager instantiates a driver for
 * a specific instance row it calls setInstanceConfig(); cfg() then
 * reads that instance's settings and falls back to the legacy global
 * settings when no instance is bound (the default instance).
 */
trait InstanceConfigurable
{
    protected ?array $instanceConfig = null;

    protected ?int $instanceId = null;

    public function setInstanceConfig(?array $settings, ?int $instanceId = null): void
    {
        $this->instanceConfig = $settings;
        $this->instanceId = $instanceId;
    }

    public function instanceId(): ?int
    {
        return $this->instanceId;
    }

    protected function cfg(string $field, ?string $default = null): ?string
    {
        if ($this->instanceId !== null) {
            if ($this->instanceConfig !== null && array_key_exists($field, $this->instanceConfig)) {
                $value = $this->instanceConfig[$field];

                return $value === null ? $default : (string) $value;
            }

            return $default;
        }

        return $this->cfgKind === 'server'
            ? ServerManager::config($this->slug(), $field, $default)
            : GatewayManager::config($this->slug(), $field, $default);
    }

    protected function setCfg(string $field, ?string $value): void
    {
        if ($this->instanceId) {
            $model = $this->cfgKind === 'server'
                ? ServerInstance::query()->find($this->instanceId)
                : GatewayInstance::query()->find($this->instanceId);

            if ($model) {
                $settings = $model->settings ?? [];
                $settings[$field] = $value;
                $model->update(['settings' => $settings]);
                $this->instanceConfig = $settings;
            }

            return;
        }

        if ($this->cfgKind === 'server') {
            ServerManager::setConfig($this->slug(), $field, $value);
        } else {
            GatewayManager::setConfig($this->slug(), $field, $value);
        }
    }
}
