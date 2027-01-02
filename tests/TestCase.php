<?php

namespace Tests;

use App\Enums\Rolle;
use App\Models\Mandant;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Symfony gibt sonst einen englischen Browser vor
        $this->withHeader('Accept-Language', 'de');
    }

    /** Jede Person sitzt an ihrem eigenen Gerät, auch wenn ein Test mitten in der Sitzung wechselt */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->app['session']->forget('geraet');

        return parent::actingAs($user, $guard);
    }

    protected function person(Mandant $mandant, Rolle $rolle = Rolle::Mitglied, array $angaben = []): User
    {
        $user = User::factory()->create($angaben);
        $mandant->mitgliedschaften()->create(['user_id' => $user->id, 'rolle' => $rolle]);

        return $user;
    }
}
