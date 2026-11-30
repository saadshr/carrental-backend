<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\User;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class ApiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'user'): User
    {
        return User::create(['name' => 'API Test', 'email' => uniqid('api-').'@example.test', 'password' => Hash::make('Test-only-pass-123'), 'role' => $role]);
    }

    private function car(array $attributes = []): Car
    {
        return Car::create(array_merge(['brand' => 'Renault', 'model' => 'Clio', 'license_plate' => uniqid('TEST-'), 'type' => 'economy', 'seats' => 5, 'price_per_day' => 250, 'status' => 'available'], $attributes));
    }

    private function dates(array $attributes = []): array
    {
        return array_merge(['start_date' => now()->addDays(2)->toDateString(), 'end_date' => now()->addDays(5)->toDateString()], $attributes);
    }

    private function requestAs(User $user, string $method, string $uri, array $data = [])
    {
        $token = JWTAuth::fromUser($user);
        $this->resetJwt();

        return $this->withToken($token)->json($method, $uri, $data);
    }

    private function resetJwt(): void
    {
        // PHPUnit reuses the application between requests; PHP HTTP workers do not.
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        JWTAuth::unsetToken();
    }

    public function test_public_catalog_filters_and_serializes_vehicle_fields(): void
    {
        $car = $this->car();
        $this->car(['brand' => 'BMW', 'model' => 'X5', 'type' => 'suv', 'price_per_day' => 1200, 'status' => 'maintenance']);
        $this->getJson('/api/cars?type=economy&status=available&max_price=300&search=Clio')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $car->id)->assertJsonStructure([['id', 'brand', 'model', 'type', 'seats', 'price_per_day', 'status']]);
        $this->getJson('/api/cars/'.$car->id)->assertOk()->assertJsonPath('model', 'Clio');
        $this->getJson('/api/cars/999999')->assertNotFound();
    }

    public function test_empty_filters_are_ignored_and_invalid_filters_return_validation_errors(): void
    {
        $this->car();
        $this->getJson('/api/cars?max_price=&type=&status=')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/cars?max_price=-1')->assertUnprocessable()->assertJsonValidationErrors('max_price');
    }

    public function test_registration_cannot_escalate_role_or_expose_password(): void
    {
        $this->postJson('/api/register', ['name' => 'New Customer', 'email' => 'new@example.test', 'password' => 'Test-only-pass-123', 'role' => 'admin'])->assertCreated()->assertJsonPath('user.role', 'user')->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']])->assertJsonMissingPath('user.password');
        $this->postJson('/api/register', ['email' => 'invalid', 'password' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_login_me_logout_and_jwt_revocation(): void
    {
        $user = $this->user();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnauthorized();
        $token = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Test-only-pass-123'])->assertOk()->json('token');
        $this->resetJwt();
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('id', $user->id)->assertJsonMissingPath('password');
        $this->resetJwt();
        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->resetJwt();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_guests_and_customers_cannot_use_admin_endpoints(): void
    {
        $this->getJson('/api/reservations')->assertUnauthorized();
        $this->withToken('invalid-token')->getJson('/api/me')->assertUnauthorized();
        $customer = $this->user();
        foreach ([['GET', '/api/admin/dashboard'], ['GET', '/api/admin/reservations'], ['POST', '/api/cars'], ['PUT', '/api/cars/1'], ['DELETE', '/api/cars/1'], ['PUT', '/api/admin/reservations/1/confirm']] as [$method, $uri]) {
            $this->requestAs($customer, $method, $uri)->assertForbidden();
        }
    }

    public function test_admin_vehicle_crud_and_update_validation(): void
    {
        $admin = $this->user('admin');
        $payload = ['brand' => 'Dacia', 'model' => 'Logan', 'license_plate' => 'TEST-CRUD', 'type' => 'economy', 'price_per_day' => 200, 'seats' => 5];
        $id = $this->requestAs($admin, 'POST', '/api/cars', $payload)->assertCreated()->json('id');
        $this->requestAs($admin, 'PUT', '/api/cars/'.$id, ['price_per_day' => 225])->assertOk();
        $this->requestAs($admin, 'PUT', '/api/cars/'.$id, ['price_per_day' => -1, 'status' => 'unknown', 'seats' => 99])->assertUnprocessable()->assertJsonValidationErrors(['price_per_day', 'status', 'seats']);
        $this->assertDatabaseHas('cars', ['id' => $id, 'price_per_day' => 225, 'status' => 'available']);
        $this->requestAs($admin, 'DELETE', '/api/cars/'.$id)->assertOk();
        $this->assertDatabaseMissing('cars', ['id' => $id]);
    }

    public function test_duplicate_license_plate_is_rejected_for_create_and_update(): void
    {
        $first = $this->car();
        $second = $this->car();
        $admin = $this->user('admin');
        $this->requestAs($admin, 'POST', '/api/cars', $first->toArray())->assertUnprocessable()->assertJsonValidationErrors('license_plate');
        $this->requestAs($admin, 'PUT', '/api/cars/'.$second->id, ['license_plate' => $first->license_plate])->assertUnprocessable()->assertJsonValidationErrors('license_plate');
        $this->requestAs($admin, 'PUT', '/api/cars/'.$first->id, ['license_plate' => $first->license_plate])->assertOk();
    }

    public function test_reservation_uses_server_price_and_owner_and_marks_vehicle_rented(): void
    {
        $user = $this->user();
        $car = $this->car();
        $this->requestAs($user, 'POST', '/api/reservations', $this->dates(['car_id' => $car->id, 'total_price' => 1, 'user_id' => 999]))->assertCreated()->assertJsonPath('user_id', $user->id)->assertJsonPath('status', 'pending')->assertJsonPath('total_days', 3)->assertJsonPath('car.status', 'rented');
        $this->assertDatabaseHas('reservations', ['car_id' => $car->id, 'total_price' => 750]);
        $this->requestAs($user, 'POST', '/api/reservations', $this->dates(['car_id' => $car->id]))->assertStatus(400);
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_invalid_dates_and_unavailable_cars_are_rejected_without_writes(): void
    {
        $user = $this->user();
        $car = $this->car();
        foreach ([['start_date' => now()->subDay()->toDateString()], ['end_date' => now()->addDay()->toDateString()], ['start_date' => 'invalid'], ['car_id' => 999999]] as $invalid) {
            $this->requestAs($user, 'POST', '/api/reservations', $this->dates(array_merge(['car_id' => $car->id], $invalid)))->assertUnprocessable();
        }
        $car->update(['status' => 'maintenance']);
        $this->requestAs($user, 'POST', '/api/reservations', $this->dates(['car_id' => $car->id]))->assertStatus(400);
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_customer_only_sees_and_cancels_owned_reservations(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $car = $this->car();
        $id = $this->requestAs($owner, 'POST', '/api/reservations', $this->dates(['car_id' => $car->id]))->json('id');
        $this->requestAs($other, 'GET', '/api/reservations')->assertOk()->assertJsonCount(0);
        $this->requestAs($other, 'PUT', '/api/reservations/'.$id.'/cancel')->assertNotFound();
        $this->requestAs($owner, 'GET', '/api/reservations')->assertOk()->assertJsonCount(1)->assertJsonStructure([['car', 'start_date', 'end_date', 'total_price', 'status']]);
        $this->requestAs($owner, 'PUT', '/api/reservations/'.$id.'/cancel')->assertOk()->assertJsonPath('reservation.status', 'cancelled');
        $this->assertDatabaseHas('cars', ['id' => $car->id, 'status' => 'available']);
        $this->requestAs($owner, 'PUT', '/api/reservations/'.$id.'/cancel')->assertStatus(400);
    }

    public function test_only_pending_reservations_can_be_confirmed_and_confirmed_bookings_can_be_cancelled(): void
    {
        $owner = $this->user();
        $admin = $this->user('admin');
        $car = $this->car();
        $id = $this->requestAs($owner, 'POST', '/api/reservations', $this->dates(['car_id' => $car->id]))->json('id');
        $this->requestAs($admin, 'PUT', '/api/admin/reservations/'.$id.'/confirm')->assertOk()->assertJsonPath('status', 'confirmed')->assertJsonStructure(['car', 'user']);
        $this->requestAs($admin, 'PUT', '/api/admin/reservations/'.$id.'/confirm')->assertStatus(400);
        $this->requestAs($owner, 'PUT', '/api/reservations/'.$id.'/cancel')->assertOk();
        $this->requestAs($admin, 'PUT', '/api/admin/reservations/'.$id.'/confirm')->assertStatus(400);
        $this->assertDatabaseHas('reservations', ['id' => $id, 'status' => 'cancelled']);
    }

    public function test_failed_vehicle_update_rolls_back_reservation_creation(): void
    {
        $user = $this->user();
        $car = $this->car();
        Car::updating(function () {
            throw new \RuntimeException('Simulated persistence failure');
        });
        try {
            $this->requestAs($user, 'POST', '/api/reservations', $this->dates(['car_id' => $car->id]))->assertStatus(500);
            $this->assertDatabaseCount('reservations', 0);
            $this->assertDatabaseHas('cars', ['id' => $car->id, 'status' => 'available']);
        } finally {
            Car::flushEventListeners();
        }
    }

    public function test_dashboard_statistics_are_scoped_and_admin_statistics_include_real_fleet(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $admin = $this->user('admin');
        $car = $this->car();
        $this->requestAs($owner, 'POST', '/api/reservations', $this->dates(['car_id' => $car->id]))->assertCreated();
        $this->requestAs($owner, 'GET', '/api/dashboard')->assertOk()->assertJsonPath('total_reservations', 1)->assertJsonPath('pending_reservations', 1)->assertJsonStructure(['confirmed_reservations', 'total_spent', 'recent_reservations']);
        $this->requestAs($other, 'GET', '/api/dashboard')->assertOk()->assertJsonPath('total_reservations', 0);
        $this->requestAs($admin, 'GET', '/api/admin/dashboard')->assertOk()->assertJsonPath('total_cars', 1)->assertJsonPath('rented_cars', 1)->assertJsonPath('total_reservations', 1);
        $this->requestAs($admin, 'GET', '/api/admin/reservations')->assertOk()->assertJsonStructure([['car', 'user']]);
    }

    public function test_cors_allows_local_frontend_and_rejects_unknown_origins(): void
    {
        $this->withHeaders(['Origin' => 'http://127.0.0.1:3000', 'Access-Control-Request-Method' => 'POST', 'Access-Control-Request-Headers' => 'authorization,content-type'])->options('/api/reservations')->assertSuccessful()->assertHeader('Access-Control-Allow-Origin', 'http://127.0.0.1:3000');
        $response = $this->withHeaders(['Origin' => 'https://untrusted.example', 'Access-Control-Request-Method' => 'POST'])->options('/api/reservations');
        $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function test_demo_admin_requires_an_explicit_password_and_is_never_created_in_production(): void
    {
        $repository = Env::getRepository();
        $original = $repository->get('SAADRENT_DEMO_PASSWORD');
        try {
            $repository->clear('SAADRENT_DEMO_PASSWORD');
            $this->seed(CarSeeder::class);
            $this->assertDatabaseCount('users', 0);
            $repository->set('SAADRENT_DEMO_PASSWORD', 'Test-only-seed-password');
            $this->app['env'] = 'production';
            $this->app->make(CarSeeder::class)->run();
            $this->assertDatabaseCount('users', 0);
        } finally {
            $this->app['env'] = 'testing';
            $repository->clear('SAADRENT_DEMO_PASSWORD');
            if ($original !== null) {
                $repository->set('SAADRENT_DEMO_PASSWORD', $original);
            }
        }
    }

    public function test_demo_seeding_does_not_reset_an_existing_admin_password(): void
    {
        $repository = Env::getRepository();
        $original = $repository->get('SAADRENT_DEMO_PASSWORD');
        try {
            $repository->clear('SAADRENT_DEMO_PASSWORD');
            $repository->set('SAADRENT_DEMO_PASSWORD', 'Test-only-seed-password');
            $existing = $this->user('admin');
            $existing->update(['email' => 'admin@carrental.com']);
            $hash = $existing->password;
            $this->seed(CarSeeder::class);
            $this->assertSame($hash, $existing->fresh()->password);
            $this->assertDatabaseCount('users', 1);
        } finally {
            $repository->clear('SAADRENT_DEMO_PASSWORD');
            if ($original !== null) {
                $repository->set('SAADRENT_DEMO_PASSWORD', $original);
            }
        }
    }
}
