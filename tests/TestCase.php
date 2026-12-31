<?php

namespace Tests;

use App\Enums\Rolle;
use App\Models\Mandant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function person(Mandant $mandant, Rolle $rolle = Rolle::Mitglied, array $angaben = []): User
    {
        $user = User::factory()->create($angaben);
        $mandant->mitgliedschaften()->create(['user_id' => $user->id, 'rolle' => $rolle]);

        return $user;
    }
}
