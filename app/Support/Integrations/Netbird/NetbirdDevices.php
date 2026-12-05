<?php

namespace App\Support\Integrations\Netbird;

use App\Models\Integration;
use App\Models\Machine;
use App\Models\NetbirdChange;
use App\Models\NetbirdPeer;
use App\Support\Integrations\IntegrationFailed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * A NetBird account's peers as last seen, and which of them are the
 * workspace's machines: a peer a change put there, then one whose NetBird
 * address is on a machine's interface, then one whose connection IP is the
 * machine's public IP, then one with the machine's hostname. A match has to
 * be the only one.
 */
final class NetbirdDevices
{
    /**
     * Lists the peers, keeps them, drops vanished ones and links new ones.
     *
     * @return Collection<int, NetbirdPeer>
     *
     * @throws IntegrationFailed
     */
    public function sync(Integration $integration): Collection
    {
        $provider = $integration->provider();
        if (! $provider instanceof NetbirdProvider) {
            return collect();
        }
        $peers = $provider->client($integration)->peers();
        $kept = [];

        foreach ($peers as $peer) {
            $id = self::text($peer['id'] ?? null, 64);
            if ($id === null) {
                continue;
            }
            $row = NetbirdPeer::query()->firstOrNew(['integration_id' => $integration->id, 'peer_id' => $id]);
            $row->fill([
                'name' => self::text($peer['name'] ?? null) ?? self::text($peer['hostname'] ?? null) ?? '',
                'hostname' => self::text($peer['hostname'] ?? null) ?? '',
                'ip' => self::ip($peer['ip'] ?? null),
                'ipv6' => self::ip($peer['ipv6'] ?? null),
                'dns_label' => self::text($peer['dns_label'] ?? null),
                'os' => self::text($peer['os'] ?? null, 40),
                'version' => self::text($peer['version'] ?? null, 80),
                'groups' => self::groups($peer['groups'] ?? null),
                'connection_ip' => self::ip($peer['connection_ip'] ?? null),
                'connected' => is_bool($peer['connected'] ?? null) ? $peer['connected'] : null,
                'created_at_peer' => self::time($peer['created_at'] ?? null),
                'last_seen_at' => self::time($peer['last_seen'] ?? null),
                'synced_at' => now(),
            ]);
            $row->save();
            $kept[] = $row->id;
        }

        NetbirdPeer::query()->where('integration_id', $integration->id)->whereNotIn('id', $kept)->delete();
        $this->link($integration);
        $integration->forceFill(['meta' => [...($integration->meta ?? []), 'peers' => count($kept)]])->save();

        return $this->rows($integration);
    }

    /** @return Collection<int, NetbirdPeer> */
    public function rows(Integration $integration): Collection
    {
        return NetbirdPeer::query()->where('integration_id', $integration->id)
            ->with('machine:id,workspace_id,name,provider,icon_path')
            ->orderByRaw('machine_id is null')->orderBy('hostname')->get();
    }

    public function link(Integration $integration): void
    {
        $rows = NetbirdPeer::query()->where('integration_id', $integration->id)->get();
        $machines = $integration->workspace->machines()->get(['id', 'workspace_id', 'name', 'ip_address', 'facts']);

        foreach ($rows as $row) {
            if ($row->machine_id !== null && ! $machines->contains('id', $row->machine_id)) {
                $row->forceFill(['machine_id' => null, 'linked_by' => null])->save();
            }
        }

        $taken = $rows->pluck('machine_id')->filter()->all();
        $free = $machines->reject(fn (Machine $machine) => in_array($machine->id, $taken, true))->values();

        // Count hostname candidates before linking rows, so row order can't
        // turn multiple possible peers into an apparently unique match.
        $hostnameMatches = [];
        foreach ($rows->filter(fn (NetbirdPeer $candidate) => $candidate->machine_id === null) as $candidate) {
            foreach ($machines as $machine) {
                if (self::byHostname($candidate, $machine)) {
                    $hostnameMatches[$machine->id] = ($hostnameMatches[$machine->id] ?? 0) + 1;
                }
            }
        }

        foreach ($rows->whereNull('machine_id') as $row) {
            foreach ([NetbirdPeer::ADDRESS => self::byAddress(...), NetbirdPeer::CONNECTION => self::byConnection(...), NetbirdPeer::HOSTNAME => self::byHostname(...)] as $how => $test) {
                $found = $free->filter(fn (Machine $machine) => $test($row, $machine))->values();
                if ($found->count() !== 1) {
                    continue;
                }
                if ($how === NetbirdPeer::HOSTNAME && ($hostnameMatches[$found->first()->id] ?? 0) !== 1) {
                    continue;
                }
                $row->forceFill(['machine_id' => $found->first()->id, 'linked_by' => $how])->save();
                $free = $free->reject(fn (Machine $machine) => $machine->id === $found->first()->id)->values();
                break;
            }
        }
    }

    /** The machine's peer on any of the workspace's NetBird accounts. */
    public static function of(Machine $machine): ?NetbirdPeer
    {
        return NetbirdPeer::query()->where('machine_id', $machine->id)
            ->whereHas('integration', fn ($query) => $query->where('workspace_id', $machine->workspace_id)->where('provider', 'netbird'))
            ->with('integration')->latest('id')->first();
    }

    /** @return array<string, mixed> */
    public static function peerProps(NetbirdPeer $peer): array
    {
        return [
            'id' => $peer->id,
            'peerId' => $peer->peer_id,
            'name' => $peer->name,
            'hostname' => $peer->hostname,
            'address' => $peer->address(),
            'dnsLabel' => $peer->dns_label,
            'os' => $peer->os,
            'version' => $peer->version,
            'online' => $peer->online(),
            'lastSeen' => $peer->last_seen_at?->toIso8601String(),
            'linkedBy' => $peer->linked_by,
        ];
    }

    /**
     * The account page's peer list: every peer, which are machines, and the
     * machines that could still join.
     *
     * @return array<string, mixed>
     */
    public function accountProps(Integration $integration): array
    {
        $error = null;
        try {
            $rows = $this->sync($integration);
        } catch (IntegrationFailed $e) {
            $error = $e->getMessage();
            $rows = $this->rows($integration);
        } catch (Throwable $e) {
            report($e);
            $error = __('The peer list couldn’t be loaded. Try again in a minute.');
            $rows = $this->rows($integration);
        }
        $changes = NetbirdChange::query()->where('integration_id', $integration->id)
            ->where('state', NetbirdChange::RUNNING)
            ->with('machine:id,name')->latest('id')->get()->unique('machine_id');
        $on = [...$rows->pluck('machine_id')->filter()->all(), ...$changes->pluck('machine_id')->all()];
        $machines = $integration->workspace->machines()->orderBy('name')->get();

        return [
            'peers' => array_values($rows->map(fn (NetbirdPeer $row) => [
                ...self::peerProps($row),
                'machine' => $row->machine === null ? null : [
                    'id' => $row->machine->id,
                    'name' => $row->machine->name,
                    'href' => '/machines/'.$row->machine->id,
                ],
            ])->all()),
            'machines' => array_values($machines->reject(fn (Machine $machine) => in_array($machine->id, $on, true))->map(fn (Machine $machine) => [
                'id' => $machine->id,
                'name' => $machine->name,
                'provider' => $machine->provider,
            ])->all()),
            'changes' => array_values($changes->map(fn (NetbirdChange $change) => [
                'id' => $change->id,
                'kind' => $change->kind,
                'state' => $change->state,
                'step' => $change->step,
                'manual' => $change->manual,
                'error' => $change->error,
                'machine' => ['id' => $change->machine->id, 'name' => $change->machine->name],
            ])->all()),
            'error' => $error,
        ];
    }

    private static function byAddress(NetbirdPeer $row, Machine $machine): bool
    {
        $own = [];
        foreach ($machine->facts['interfaces'] ?? [] as $interface) {
            foreach ((array) ($interface['addresses'] ?? []) as $address) {
                $own[] = strtolower(explode('/', (string) $address)[0]);
            }
        }

        return array_intersect(array_filter([strtolower((string) $row->ip), strtolower((string) $row->ipv6)]), $own) !== [];
    }

    private static function byConnection(NetbirdPeer $row, Machine $machine): bool
    {
        return $row->connection_ip !== null
            && $machine->ip_address !== ''
            && strcasecmp($row->connection_ip, $machine->ip_address) === 0;
    }

    private static function byHostname(NetbirdPeer $row, Machine $machine): bool
    {
        $name = strtolower($row->hostname);
        if ($name === '') {
            return false;
        }
        $hostname = strtolower((string) ($machine->facts['hostname'] ?? ''));

        return $name === $hostname || $name === strtolower($machine->name);
    }

    private static function text(mixed $value, int $max = 255): ?string
    {
        return is_string($value) && $value !== '' ? mb_substr($value, 0, $max) : null;
    }

    /** @return list<string> */
    private static function groups(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($group) => is_array($group) ? self::text($group['id'] ?? null, 64) : self::text($group, 64),
            $values,
        )));
    }

    private static function ip(mixed $value): ?string
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false ? $value : null;
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '' || str_starts_with($value, '0001-')) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
