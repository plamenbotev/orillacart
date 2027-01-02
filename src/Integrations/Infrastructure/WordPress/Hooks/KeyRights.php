<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Infrastructure\WordPress\Hooks;

use OrillaCart\Integrations\Infrastructure\WordPress\ApiKeyRequest;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\StaffRoles;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * Holds a request made with a key to the key's role (design 78): whatever WordPress asks whether the key's user
 * may do, the answer is no unless the role's capabilities allow it too. The user's own are asked as always, so the
 * key does what its role allows and its maker may do, as both stand at this call. An allow-list: a key whose role
 * is gone, or was never chosen, may do nothing.
 *
 * Asked where WordPress works out what a capability needs (map_meta_cap), not where it reads the user's own: a
 * network's super admin is never asked for theirs, and their key is held to its role all the same.
 */
#[AsHook('map_meta_cap', method: 'within', filter: true, priority: 10000, arguments: 3, anySite: true)]
final readonly class KeyRights
{
    public function __construct(private ApiKeyRequest $request, private StaffRoles $roles) {}

    public function within(mixed $needed, mixed $capability, mixed $userId): mixed
    {
        $key = $this->request->key;
        if ($key === null || !\is_array($needed) || !\is_int($userId) || $userId !== $key->userId) {
            return $needed;
        }
        $allowed = $this->roles->find($key->role)['capabilities'] ?? [];
        foreach ($needed as $one) {
            // "exist" is what WordPress asks of anyone at all.
            if ($one !== 'exist' && !(\is_string($one) && Capability::covers($allowed, $one))) {
                return ['do_not_allow'];
            }
        }

        return $needed;
    }
}
