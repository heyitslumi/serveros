<?php

use App\Models\Activity;
use App\Models\Integration;
use App\Models\Machine;
use App\Models\NetbirdPeer;
use App\Models\Workspace;
use App\Support\Integrations\Netbird\NetbirdDevices;
use App\Support\Monitors\HostResolver;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeNetbird;

beforeEach(function () {
    Sleep::fake();
    $this->withoutDefer();
    config()->set('serveros.edition', 'cloud');
    app()->instance(HostResolver::class, new class extends HostResolver
    {
        protected function addresses(string $host): array
        {
            return ['93.184.215.14'];
        }
    });
    $this->netbird = FakeNetbird::install();
});

function netbirdConnect(Workspace $workspace, string $token = FakeNetbird::TOKEN, ?string $url = null): TestResponse
{
    $credentials = ['token' => $token];
    if ($url !== null) {
        $credentials['url'] = $url;
    }

    return test()->actingAs($workspace->owner)
        ->from($workspace->url('/integrations'))
        ->post($workspace->url('/integrations/connect/netbird'), ['credentials' => $credentials]);
}

function netbirdAccount(Workspace $workspace): Integration
{
    $credentials = ['token' => FakeNetbird::TOKEN, 'url' => 'https://api.netbird.io'];

    return $workspace->integrations()->create([
        'provider' => 'netbird',
        'label' => 'NetBird',
        'credentials' => $credentials,
        'fingerprint' => Integration::fingerprintOf('netbird', $credentials),
        'meta' => ['url' => 'https://api.netbird.io', 'peers' => 0],
        'status' => Integration::CONNECTED,
        'last_checked_at' => now(),
        'created_by' => $workspace->owner_id,
    ]);
}

/** @param  array<string, mixed>  $attributes */
function netbirdMachine(Workspace $workspace, string $name, array $attributes = []): Machine
{
    return Machine::factory()->for($workspace)->create(['name' => $name, 'ip_address' => '198.51.100.4', ...$attributes]);
}

test('connecting with a token lists the account’s peers, and the token never leaves the server', function () {
    $workspace = Workspace::factory()->create();
    $this->netbird->device('web-1', '100.64.0.9');

    netbirdConnect($workspace)->assertRedirect();

    $integration = Integration::query()->sole();
    expect($integration->provider)->toBe('netbird')
        ->and($integration->label)->toBe('NetBird')
        ->and($integration->meta)->toMatchArray(['url' => 'https://api.netbird.io', 'peers' => 1])
        ->and($integration->credential('token'))->toBe(FakeNetbird::TOKEN)
        ->and($integration->credential('url'))->toBe('https://api.netbird.io')
        ->and($this->netbird->called())->toBe(['GET peers'])
        ->and($this->netbird->calls[0]['auth'])->toBe('Token '.FakeNetbird::TOKEN)
        ->and(json_encode(Activity::query()->get()->toArray()))->not->toContain(FakeNetbird::TOKEN);

    $this->actingAs($workspace->owner)->get($workspace->url('/integrations/'.$integration->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('integration.summary', '1 peer')
            ->where('provider.capabilities.0.key', 'netbird'));
    expect(json_encode($this->get($workspace->url('/integrations/'.$integration->id))->viewData('page')))->not->toContain(FakeNetbird::TOKEN);
});

test('a token NetBird turns down is never saved', function () {
    $workspace = Workspace::factory()->create();

    netbirdConnect($workspace, 'not-the-right-token-at-all')
        ->assertSessionHasErrors(['credentials.token' => 'NetBird turned the token down. Check it’s copied in full and hasn’t been deleted.']);

    expect(Integration::query()->count())->toBe(0);
});

test('a private management URL is refused unless MONITORS_ALLOW_PRIVATE is set', function () {
    $workspace = Workspace::factory()->create();

    netbirdConnect($workspace, url: 'https://10.0.0.5')->assertSessionHasErrors('credentials.url');
    expect(Integration::query()->count())->toBe(0);
    Http::assertNothingSent();

    config()->set(['serveros.edition' => 'self-hosted', 'monitors.allow_private' => true]);
    netbirdConnect($workspace, url: 'https://10.0.0.5')->assertSessionHasNoErrors();

    expect(Integration::query()->sole()->credential('url'))->toBe('https://10.0.0.5')
        ->and($this->netbird->calls[0]['host'])->toBe('10.0.0.5');
});

test('a redirect from the management address is never followed', function () {
    $workspace = Workspace::factory()->create();
    $this->netbird->failNext('GET', 'peers', 302, [], ['Location' => 'https://elsewhere.example/api/peers']);

    netbirdConnect($workspace, url: 'https://netbird.example.com')->assertSessionHasErrors('credentials.url');

    expect(Integration::query()->count())->toBe(0)
        ->and($this->netbird->calls)->toHaveCount(1);
});

test('account page lists peers and matches machines by peer address, connection IP and hostname', function () {
    $workspace = Workspace::factory()->create();
    $account = netbirdAccount($workspace);

    $byAddress = netbirdMachine($workspace, 'web-1', ['facts' => ['hostname' => 'web-1', 'interfaces' => [['name' => 'eth0', 'addresses' => ['100.64.0.11/32']]]]]);
    $byConnection = netbirdMachine($workspace, 'db-1', ['ip_address' => '203.0.113.9', 'facts' => ['hostname' => 'db-1', 'interfaces' => []]]);
    $byHostname = netbirdMachine($workspace, 'cache-1', ['facts' => ['hostname' => 'cache-1', 'interfaces' => []]]);

    $this->netbird->device('web-1', '100.64.0.11', ['connection_ip' => '198.51.100.98']);
    $this->netbird->device('db-host', '100.64.0.12', ['connection_ip' => '203.0.113.9']);
    $this->netbird->device('cache-1', '100.64.0.14', ['connection_ip' => '198.51.100.99']);

    $props = app(NetbirdDevices::class)->accountProps($account);
    $peers = collect($props['peers'])->keyBy('hostname');

    expect($peers)->toHaveCount(3)
        ->and($peers['web-1']['machine']['id'])->toBe($byAddress->id)
        ->and($peers['web-1']['linkedBy'])->toBe(NetbirdPeer::ADDRESS)
        ->and($peers['db-host']['machine']['id'])->toBe($byConnection->id)
        ->and($peers['db-host']['linkedBy'])->toBe(NetbirdPeer::CONNECTION)
        ->and($peers['cache-1']['machine']['id'])->toBe($byHostname->id)
        ->and($peers['cache-1']['linkedBy'])->toBe(NetbirdPeer::HOSTNAME)
        ->and($props['machines'])->toBe([])
        ->and($props['error'])->toBeNull()
        ->and($account->fresh()->meta['peers'])->toBe(3);
});

test('ambiguous peer matches do not link the wrong machine', function () {
    $workspace = Workspace::factory()->create();
    $account = netbirdAccount($workspace);

    $dup = netbirdMachine($workspace, 'dup', ['ip_address' => '198.51.100.5', 'facts' => ['hostname' => 'dup', 'interfaces' => []]]);
    $this->netbird->device('dup', '100.64.0.30', ['connection_ip' => '198.51.100.99']);
    $this->netbird->device('dup', '100.64.0.31', ['connection_ip' => '198.51.100.98']);

    $byAddress = netbirdMachine($workspace, 'address-host', ['facts' => ['hostname' => 'address-host', 'interfaces' => [['name' => 'eth0', 'addresses' => ['100.64.0.21/32']]]]]);
    $byName = netbirdMachine($workspace, 'name-host', ['facts' => ['hostname' => 'name-host', 'interfaces' => []]]);
    $this->netbird->device('name-host', '100.64.0.21', ['connection_ip' => '198.51.100.97']);

    app(NetbirdDevices::class)->sync($account);

    expect(NetbirdPeer::query()->whereNull('machine_id')->count())->toBe(2)
        ->and(NetbirdPeer::query()->where('machine_id', $byAddress->id)->value('linked_by'))->toBe(NetbirdPeer::ADDRESS)
        ->and(NetbirdPeer::query()->where('machine_id', $byName->id)->exists())->toBeFalse()
        ->and(NetbirdPeer::query()->where('machine_id', $dup->id)->exists())->toBeFalse();
});

test('vanished peers are removed and a linked peer keeps its machine', function () {
    $workspace = Workspace::factory()->create();
    $account = netbirdAccount($workspace);
    $machine = netbirdMachine($workspace, 'web-1', ['facts' => ['hostname' => 'web-1', 'interfaces' => [['name' => 'eth0', 'addresses' => ['100.64.0.11/32']]]]]);

    $kept = $this->netbird->device('web-1', '100.64.0.11');
    $gone = $this->netbird->device('old', '100.64.0.44');

    app(NetbirdDevices::class)->sync($account);
    expect(NetbirdPeer::query()->count())->toBe(2);

    unset($this->netbird->peers[$gone]);
    $rows = app(NetbirdDevices::class)->sync($account);

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->peer_id)->toBe($kept)
        ->and($rows->first()->machine_id)->toBe($machine->id);
});

test('integration page defers the NetBird peer list', function () {
    $workspace = Workspace::factory()->create();
    $account = netbirdAccount($workspace);
    $this->netbird->device('web-1', '100.64.0.9');

    $props = null;
    $this->actingAs($workspace->owner)->get($workspace->url('/integrations/'.$account->id))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $page->loadDeferredProps(function (Assert $reload) use (&$props) {
                $props = $reload->toArray()['props']['netbird'];
            });
        });

    expect($props['peers'])->toHaveCount(1)
        ->and($props['peers'][0]['hostname'])->toBe('web-1')
        ->and(json_encode($props))->not->toContain(FakeNetbird::TOKEN);
});
