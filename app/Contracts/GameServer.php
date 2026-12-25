<?php

namespace App\Contracts;

use App\Models\Service;
use App\Models\User;

/**
 * Contract every server-integration folder must implement.
 *
 * A server lives in Servers/{Slug}/ with a config.json file and a
 * Server.php class implementing this interface. Auto-discovered by
 * App\Services\ServerManager.
 */
interface GameServer
{
    /**
     * Machine name, e.g. "pterodactyl".
     */
    public function slug(): string;

    /**
     * Fetch selectable options from the panel (nests, eggs, nodes...).
     * Used to build the admin product form dynamically.
     *
     * @return array<string, mixed>
     */
    public function fetchOptions(): array;

    /**
     * Provision the server after the first invoice is paid.
     */
    public function createServer(Service $service, array $settings, array $properties): void;

    public function suspendServer(Service $service, array $settings, array $properties): void;

    public function unsuspendServer(Service $service, array $settings, array $properties): void;

    public function terminateServer(Service $service, array $settings, array $properties): void;

    /**
     * Change resources (memory/cpu/disk...) without deleting the server.
     */
    public function upgradeServer(Service $service, array $settings, array $properties): void;

    /** Hand panel ownership of the server to a new site user (service transfer). */
    public function transferServer(Service $service, User $newOwner, array $settings, array $properties): void;

    /** Rename the panel server (details endpoint requires name + current owner). */
    public function renameServer(Service $service, string $name, array $settings, array $properties): void;

    /**
     * Direct login URL for the customer (SSO) if the panel supports it.
     */
    public function loginUrl(Service $service, array $settings, array $properties): ?string;

    /**
     * Node health for the public status page.
     *
     * @return array<int, array{node: string, online: bool, detail?: string}>
     */
    public function nodeStatus(): array;

    /**
     * Verify the panel connection and credentials.
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array;

    /** Power signal (start/stop/restart/kill) via the panel client API. */
    public function powerAction(Service $service, string $signal): bool;

    /** @return array<int, array<string, mixed>> */
    public function eggsForNest(int $nestId): array;

    /** @return array<int, array<string, mixed>> */
    public function allocationsForNode(int $nodeId): array;

    /**
     * Bind this driver instance to a configured instance row
     * (multi-instance support; null = the default/global config).
     *
     * @param  array<string, mixed>|null  $settings
     */
    public function setInstanceConfig(?array $settings, ?int $instanceId = null): void;

    public function instanceId(): ?int;

    /**
     * Product-form field definitions (Paymenter-style getProductConfig).
     * The admin product form renders whatever the driver returns, so a
     * new driver needs no core form changes. Each field is an array with
     * at least name/label/type; select fields carry 'options' (id => label).
     *
     * @param  array<string, mixed>  $values  current settings values
     * @return array<int, array<string, mixed>>
     */
    public function getProductConfig(array $values = []): array;

    /**
     * Extra customer-facing actions for the service page
     * (Paymenter-style getActions). Each action is
     * ['type' => 'button'|'power', 'label' => string] plus 'url' or 'signal'.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getServiceActions(Service $service): array;
}
