<?php

namespace App\Services\Pterodactyl;

use App\Models\Setting;

/**
 * Tiny indirection so PterodactylClient does not depend on ServerManager
 * (which would be a circular reference from Servers/Pterodactyl/Server.php).
 */
class ServerManagerConfig
{
    public static function get(string $field, ?string $default = null): ?string
    {
        return Setting::get('server.pterodactyl.'.$field, $default);
    }
}
