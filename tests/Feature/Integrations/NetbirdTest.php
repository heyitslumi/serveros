<?php

use App\Models\Activity;
use App\Models\Integration;
use App\Models\Workspace;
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
