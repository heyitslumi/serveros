<?php

use App\Models\User;
use App\Sso\Models\TrackedSsoSession;
use App\Sso\SsoSessionTracker;
use Illuminate\Support\Facades\Auth;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Passkey;
use Symfony\Component\HttpFoundation\Cookie;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialRequestOptions;

function rememberCookie($response): ?Cookie
{
    return collect($response->headers->getCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
}

function comeBackWith(Cookie $cookie)
{
    Auth::forgetGuards();
    test()->flushSession();

    return test()->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get('/settings/profile');
}

test('ticking Remember me keeps you signed in after the session ends', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);

    $cookie = rememberCookie($response);
    expect($cookie)->not->toBeNull();

    comeBackWith($cookie)->assertOk();
    expect(Auth::id())->toBe($user->id)
        ->and(Auth::viaRemember())->toBeTrue();
});

test('without Remember me there is no remember cookie', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
    expect(rememberCookie($response))->toBeNull();
});

test('signing out on one device leaves your other remembered devices signed in', function () {
    $user = User::factory()->create();

    $phone = rememberCookie($this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']));

    Auth::forgetGuards();
    $this->flushSession();
    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);
    $this->post('/logout');
    $this->assertGuest();

    comeBackWith($phone)->assertOk();
    expect(Auth::id())->toBe($user->id);
});

test('signing someone out everywhere still ends their remembered devices', function () {
    $user = User::factory()->create();
    $phone = rememberCookie($this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']));

    $user->fresh()->signOutEverywhere();

    comeBackWith($phone)->assertRedirect();
    $this->assertGuest();
});

test('the sign-in page asks for passkey sign-ins to be remembered, and they are', function () {
    $user = User::factory()->create();
    $passkey = Passkey::query()->forceCreate(['user_id' => $user->id, 'name' => 'Laptop', 'credential_id' => 'abc', 'credential' => []]);

    app()->bind(VerifyPasskey::class, fn () => new class($passkey) extends VerifyPasskey
    {
        public function __construct(private Passkey $passkey) {}

        public function __invoke($credential, $options, $user = null): Passkey
        {
            return $this->passkey;
        }
    });
    app()->bind(PasskeyVerificationRequest::class, fn () => new class extends PasskeyVerificationRequest
    {
        public function rules(): array
        {
            return ['remember' => ['boolean']];
        }

        protected function passedValidation(): void {}

        public function credential(): PublicKeyCredential
        {
            return Mockery::mock(PublicKeyCredential::class);
        }

        public function verificationOptions(): PublicKeyCredentialRequestOptions
        {
            return PublicKeyCredentialRequestOptions::create('challenge');
        }
    });

    $response = $this->postJson('/passkeys/login?remember=1', []);

    $response->assertOk();
    $this->assertAuthenticatedAs($user);
    expect(rememberCookie($response))->not->toBeNull();
});

test('an SSO sign-in remembers the browser and provider logout revokes the remember cookie', function () {
    require_once __DIR__.'/../../SsoHelpers.php';
    config()->set('serveros.coming_soon', false);
    ssoFakeOidc();

    $workspace = ssoWorkspace('saml');
    $connection = ssoConnection($workspace);
    [$requestId, $relay] = ssoSamlStart($this, $workspace);

    $response = ssoSamlPost($this, $connection, ssoSamlResponse($connection, [
        'inResponseTo' => $requestId,
        'sessionIndex' => '_idp-remember-test',
    ]), $relay);

    $cookie = rememberCookie($response);
    expect($cookie)->not->toBeNull();

    $user = User::query()->where('email', 'ada@acme.com')->firstOrFail();
    $oldToken = $user->remember_token;

    $tracked = TrackedSsoSession::query()->sole();
    app(SsoSessionTracker::class)->end($tracked);

    expect($user->fresh()->remember_token)->not->toBe($oldToken);

    comeBackWith($cookie);
    $this->assertGuest();
});

test('provider logout ends a session already restored from the SSO remember cookie', function () {
    require_once __DIR__.'/../../SsoHelpers.php';
    config()->set('serveros.coming_soon', false);
    ssoFakeOidc();

    $workspace = ssoWorkspace('saml');
    $connection = ssoConnection($workspace);
    [$requestId, $relay] = ssoSamlStart($this, $workspace);

    $response = ssoSamlPost($this, $connection, ssoSamlResponse($connection, [
        'inResponseTo' => $requestId,
        'sessionIndex' => '_idp-remember-active',
    ]), $relay);

    $cookie = rememberCookie($response);
    expect($cookie)->not->toBeNull();

    comeBackWith($cookie)->assertOk();
    expect(Auth::check())->toBeTrue();

    $tracked = TrackedSsoSession::query()->sole();
    $user = $tracked->user()->firstOrFail();
    $token = $user->remember_token;
    app(SsoSessionTracker::class)->end($tracked);

    expect($user->fresh()->remember_token)->not->toBe($token)
        ->and($user->fresh()->sessions_ended_at)->not->toBeNull();

    Auth::forgetGuards();
    $this->get('/settings/profile')->assertRedirect('/login');
    $this->assertGuest();
});

test('the sign-in page shows a default-checked Remember me checkbox', function () {
    $login = file_get_contents(resource_path('js/pages/auth/Login.vue'));
    $checkbox = file_get_contents(resource_path('js/pages/auth/RememberMeCheckbox.vue'));

    expect($login)
        ->toContain('const remember = ref(true);')
        ->toContain('RememberMeCheckbox')
        ->toContain(':transform="withRemember"');
    expect($checkbox)
        ->toContain('defineModel<boolean>({ default: true })')
        ->toContain('type="checkbox"');
});
