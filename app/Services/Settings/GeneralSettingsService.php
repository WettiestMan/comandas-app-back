<?php

namespace App\Services\Settings;

use App\Enums\TableStatus;
use App\Exceptions\BusinessConflictException;
use App\Models\Ingredient;
use App\Models\OrderStatus;
use App\Models\PaymentMethod;
use App\Models\PreparationArea;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSchedule;
use App\Models\RestaurantZone;
use App\Models\Setting;
use App\Models\Table;
use App\Models\Warehouse;
use App\Support\CorrelativeCode;
use App\Support\SettingsCatalog;
use Illuminate\Support\Facades\DB;

class GeneralSettingsService
{
    public function __construct(private RestaurantSettingsService $restaurants) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function checklist(): array
    {
        $restaurant = Restaurant::query()->orderBy('id')->first();

        return [
            $this->item('restaurant', 'Datos fiscales del restaurante', 'Nombre comercial, RUC y correo de contacto.', $this->restaurantComplete($restaurant), '/settings/restaurant'),
            $this->item('branches', 'Al menos una sede', 'Registra la sucursal principal y sedes adicionales.', $restaurant?->branches()->exists() ?? false, '/settings/restaurant'),
            $this->item('kitchen', 'Áreas de cocina / KDS', 'Estaciones, tiempos objetivo y semáforos de demora.', PreparationArea::query()->exists(), '/settings/kitchen'),
            $this->item('dishes', 'Catálogo de platos', 'Precios, recetas y alérgenos del menú.', Product::query()->exists(), '/settings/dishes'),
            $this->item('supplies', 'Insumos y almacenes', 'Maestro de insumos con stock mínimo y costo promedio.', Warehouse::query()->exists() && Ingredient::query()->exists(), '/settings/supplies'),
            $this->item('payments', 'Métodos de pago activos', 'Habilita al menos un medio de cobro.', PaymentMethod::query()->where('is_active', true)->exists(), '/settings/payments'),
            $this->item('statuses', 'Flujo de estados de pedido', 'Ciclo operativo visible en comandas y KDS.', OrderStatus::query()->where('is_visible', true)->exists(), '/settings/order-statuses'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function general(): array
    {
        return [
            'system_online' => (bool) Setting::get('general', 'system_online', true),
            'auto_print_kitchen_tickets' => (bool) Setting::get('general', 'auto_print_kitchen_tickets', true),
            'require_waiter_confirmation' => (bool) Setting::get('general', 'require_waiter_confirmation', false),
            'allow_negative_stock' => (bool) Setting::get('general', 'allow_negative_stock', false),
            'default_prep_time_minutes' => (int) Setting::get('general', 'default_prep_time_minutes', 15),
            'default_service_mode' => strtoupper((string) Setting::get('general', 'default_service_mode', 'COORDINATED')) === 'AS_READY' ? 'AS_READY' : 'COORDINATED',
            'allow_change_service_mode_on_open' => (bool) Setting::get('general', 'allow_change_service_mode_on_open', true),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateGeneral(array $payload): array
    {
        Setting::put('general', 'system_online', (bool) $payload['system_online'], 'boolean');
        Setting::put('general', 'auto_print_kitchen_tickets', (bool) $payload['auto_print_kitchen_tickets'], 'boolean');
        Setting::put('general', 'require_waiter_confirmation', (bool) $payload['require_waiter_confirmation'], 'boolean');
        Setting::put('general', 'allow_negative_stock', (bool) $payload['allow_negative_stock'], 'boolean');
        Setting::put('general', 'default_prep_time_minutes', (int) $payload['default_prep_time_minutes'], 'integer');
        if (array_key_exists('default_service_mode', $payload)) {
            $mode = strtoupper((string) $payload['default_service_mode']) === 'AS_READY' ? 'AS_READY' : 'COORDINATED';
            Setting::put('general', 'default_service_mode', $mode, 'string');
        }
        if (array_key_exists('allow_change_service_mode_on_open', $payload)) {
            Setting::put('general', 'allow_change_service_mode_on_open', (bool) $payload['allow_change_service_mode_on_open'], 'boolean');
        }

        return $this->general();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function zones(): array
    {
        return RestaurantZone::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (RestaurantZone $zone) => $this->zonePayload($zone))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createZone(array $payload): array
    {
        $maxOrder = (int) RestaurantZone::query()->max('sort_order');
        $branch = $this->restaurants->primaryBranch();

        $zone = RestaurantZone::query()->create([
            'branch_id' => $branch?->id,
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            'is_active' => (bool) ($payload['is_active'] ?? true),
            'sort_order' => $maxOrder + 1,
        ]);

        return $this->zonePayload($zone);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateZone(RestaurantZone $zone, array $payload): array
    {
        $zone->fill([
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            'is_active' => (bool) ($payload['is_active'] ?? true),
        ])->save();

        return $this->zonePayload($zone->fresh());
    }

    public function deleteZone(RestaurantZone $zone): void
    {
        if ($zone->tables()->exists()) {
            throw new BusinessConflictException('No se puede eliminar: hay mesas asociadas a esta zona.');
        }

        $zone->delete();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function floorTables(): array
    {
        return Table::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Table $table) => $this->floorTablePayload($table))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createFloorTable(array $payload): array
    {
        $maxOrder = (int) Table::query()->max('sort_order');
        $isActive = (bool) ($payload['is_active'] ?? true);

        $table = Table::query()->create([
            'zone_id' => $payload['zone_id'],
            'number' => $payload['name'],
            'code' => CorrelativeCode::next('MES', 'tables'),
            'name' => $payload['name'],
            'capacity' => $payload['seats'],
            'shape' => $payload['shape'],
            'position_x' => $payload['pos_x'] ?? 0,
            'position_y' => $payload['pos_y'] ?? 0,
            'is_active' => $isActive,
            'status' => $isActive ? TableStatus::Available : TableStatus::OutOfService,
            'sort_order' => $maxOrder + 1,
        ]);

        return $this->floorTablePayload($table);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateFloorTable(Table $table, array $payload): array
    {
        $isActive = (bool) ($payload['is_active'] ?? true);

        $table->fill([
            'zone_id' => $payload['zone_id'],
            'number' => $payload['name'],
            'name' => $payload['name'],
            'capacity' => $payload['seats'],
            'shape' => $payload['shape'],
            'position_x' => $payload['pos_x'] ?? $table->position_x,
            'position_y' => $payload['pos_y'] ?? $table->position_y,
            'is_active' => $isActive,
        ]);

        if (! $isActive) {
            $table->status = TableStatus::OutOfService;
        } elseif ($table->status === TableStatus::OutOfService) {
            $table->status = TableStatus::Available;
        }

        $table->save();

        return $this->floorTablePayload($table->fresh());
    }

    public function deleteFloorTable(Table $table): void
    {
        if ($table->sessions()->exists()) {
            throw new BusinessConflictException('No se puede eliminar: la mesa tiene sesiones registradas.');
        }

        $table->delete();
    }

    /**
     * @return array{days: list<array<string, mixed>>}
     */
    public function schedule(): array
    {
        $branch = $this->restaurants->primaryBranch();
        $rows = RestaurantSchedule::query()
            ->when($branch, fn ($query) => $query->where('branch_id', $branch->id))
            ->orderBy('day_of_week')
            ->get()
            ->keyBy('day_of_week');

        $days = [];
        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $row = $rows->get($weekday);
            $days[] = [
                'weekday' => $weekday,
                'label' => SettingsCatalog::WEEKDAY_LABELS[$weekday],
                'is_open' => $row ? ! $row->is_closed : true,
                'open_time' => $row?->open_time ? substr((string) $row->open_time, 0, 5) : '12:00',
                'close_time' => $row?->close_time ? substr((string) $row->close_time, 0, 5) : '23:00',
            ];
        }

        return ['days' => $days];
    }

    /**
     * @param  array{days: list<array<string, mixed>>}  $payload
     * @return array{days: list<array<string, mixed>>}
     */
    public function updateSchedule(array $payload): array
    {
        $branch = $this->restaurants->primaryBranch();
        if (! $branch) {
            throw new BusinessConflictException('Registra una sede antes de configurar el horario.');
        }

        DB::transaction(function () use ($payload, $branch): void {
            RestaurantSchedule::query()->where('branch_id', $branch->id)->delete();

            foreach ($payload['days'] as $day) {
                RestaurantSchedule::query()->create([
                    'branch_id' => $branch->id,
                    'day_of_week' => $day['weekday'],
                    'open_time' => $day['open_time'] ?? '12:00',
                    'close_time' => $day['close_time'] ?? '23:00',
                    'is_closed' => ! (bool) ($day['is_open'] ?? true),
                ]);
            }
        });

        return $this->schedule();
    }

    /**
     * @return array<string, mixed>
     */
    public function zonePayload(RestaurantZone $zone): array
    {
        return [
            'id' => (string) $zone->id,
            'name' => $zone->name,
            'description' => $zone->description,
            'is_active' => (bool) $zone->is_active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function floorTablePayload(Table $table): array
    {
        return [
            'id' => (string) $table->id,
            'code' => $table->code,
            'name' => $table->displayName(),
            'zone_id' => (string) $table->zone_id,
            'seats' => (int) $table->capacity,
            'shape' => $table->shape === 'round' ? 'round' : 'square',
            'pos_x' => (int) $table->position_x,
            'pos_y' => (int) $table->position_y,
            'is_active' => (bool) $table->is_active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(string $key, string $label, string $description, bool $complete, string $route): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'complete' => $complete,
            'route' => $route,
        ];
    }

    private function restaurantComplete(?Restaurant $restaurant): bool
    {
        if ($restaurant === null) {
            return false;
        }

        return filled($restaurant->commercial_name)
            && filled($restaurant->tax_id)
            && filled($restaurant->email);
    }
}
