<?php

use App\Models\User;
use App\Support\DatabaseUnavailable;
use Illuminate\Database\QueryException;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

// The exact error seen on the shared host during an oil audit.
function databaseRefused(): QueryException
{
    return new QueryException(
        'mysql',
        'select * from `sessions` where `id` = ? limit 1',
        ['abc'],
        new PDOException('SQLSTATE[HY000] [2002] Operation not permitted'),
    );
}

beforeEach(function () {
    Route::get('/__test/db-down', fn () => throw databaseRefused());
    Route::post('/__test/db-down', fn () => throw databaseRefused());
    Route::get('/api/__test/db-down', fn () => throw databaseRefused());
});

it('shows a plain-language 503 page when the database refuses connections', function () {
    $response = $this->get('/__test/db-down');

    $response->assertStatus(503)
        ->assertHeader('Retry-After', '60')
        ->assertSee('Server database sedang tidak bisa dihubungi')
        ->assertSee('Muat ulang halaman')
        ->assertSee('DB-2002')
        ->assertDontSee('Isian terakhir belum tersimpan')
        ->assertDontSee('SQLSTATE')
        ->assertDontSee('sessions');
});

it('tells the user their form was not saved when a submit hits the outage', function () {
    $this->post('/__test/db-down')
        ->assertStatus(503)
        ->assertSee('Isian terakhir belum tersimpan')
        ->assertSee('Kembali ke formulir');
});

it('answers API clients with JSON instead of the page', function () {
    $this->getJson('/api/__test/db-down')
        ->assertStatus(503)
        ->assertJson(['message' => 'Database sedang tidak bisa dihubungi. Coba lagi dalam 1 menit.']);
});

it('leaves ordinary SQL bugs alone', function () {
    $bug = new QueryException(
        'mysql',
        'select missing from machines',
        [],
        new PDOException("SQLSTATE[42S22]: Column not found: 1054 Unknown column 'missing'"),
    );

    expect(DatabaseUnavailable::matches($bug))->toBeFalse()
        ->and(DatabaseUnavailable::matches(databaseRefused()))->toBeTrue()
        ->and(DatabaseUnavailable::matches(new RuntimeException('Lost connection to Redis')))->toBeFalse();
});

it('uses the Indonesian page for missing pages', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('Halaman tidak ditemukan');
});

it('uses the Indonesian page when a role is not allowed', function () {
    Route::middleware(['web', 'auth', 'role:ADMIN'])->get('/__test/admin-only', fn () => 'ok');

    $user = User::factory()->create(['role' => 'SUPERVISOR']);

    $this->actingAs($user)
        ->get('/__test/admin-only')
        ->assertForbidden()
        ->assertSee('Anda tidak punya akses ke halaman ini');
});

it('never shows the debug page in production, even with APP_DEBUG on', function () {
    config(['app.debug' => true]);
    $this->app['env'] = 'production';
    Route::get('/__test/boom', fn () => throw new RuntimeException('secret internals'));

    $this->get('/__test/boom')
        ->assertStatus(500)
        ->assertSee('Terjadi kesalahan di server')
        ->assertDontSee('secret internals');
});

it('keeps validation redirects working in production', function () {
    $this->app['env'] = 'production';
    Route::middleware(StartSession::class)->post('/__test/validate', fn () => request()->validate(['name' => 'required']));

    $this->post('/__test/validate')
        ->assertRedirect()
        ->assertSessionHasErrors('name');
});
