<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\CancellationReason;
use App\Models\OrderStatus;
use App\Models\PaymentMethod;
use App\Models\PreparationArea;
use App\Models\Product;
use App\Models\RestaurantZone;
use App\Models\Table;
use App\Models\WasteReasonModel;
use App\Services\Settings\DishSettingsService;
use App\Services\Settings\GeneralSettingsService;
use App\Services\Settings\InventorySettingsService;
use App\Services\Settings\KitchenAreaSettingsService;
use App\Services\Settings\OrderStatusSettingsService;
use App\Services\Settings\PaymentSettingsService;
use App\Services\Settings\ReasonSettingsService;
use App\Services\Settings\RestaurantSettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Instala el catálogo de demostración (mismos datos que los mocks del frontend).
 *
 *   php artisan db:seed --class=SettingsDemoSeeder
 *
 * Idempotente: si el nombre ya existe, no duplica. Los códigos (INS/PLT/ENT/BEB/POS/ALM/SED/PAG/CAN/MER/MES)
 * los genera CorrelativeCode en el create de cada servicio.
 */
class SettingsDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedCatalog();
        });
    }

    private function seedCatalog(): void
    {
        $restaurants = app(RestaurantSettingsService::class);
        $kitchen = app(KitchenAreaSettingsService::class);
        $inventory = app(InventorySettingsService::class);
        $dishes = app(DishSettingsService::class);
        $payments = app(PaymentSettingsService::class);
        $reasons = app(ReasonSettingsService::class);
        $statuses = app(OrderStatusSettingsService::class);
        $general = app(GeneralSettingsService::class);

        $restaurants->updateRestaurant([
            'commercial_name' => 'Restaurante Sabores del Perú',
            'legal_name' => 'Sabores del Perú Gastronomía S.A.C.',
            'tax_id' => '20601234567',
            'phone' => '+51 (01) 445-6789',
            'email' => 'contacto@saboresdelperu.pe',
            'address' => 'Av. Larco 789, Miraflores, Lima',
            'currency' => 'PEN',
            'currency_symbol' => 'S/',
            'timezone' => 'America/Lima',
            'service_charge_percent' => 0,
            'apply_service_charge_to_all_accounts' => false,
        ]);

        if (! Branch::query()->exists()) {
            $restaurants->createBranch([
                'name' => 'Sede Principal Miraflores',
                'address' => 'Av. Larco 789, Miraflores',
                'is_primary' => true,
            ]);
        }

        $general->updateGeneral([
            'system_online' => true,
            'auto_print_kitchen_tickets' => true,
            'require_waiter_confirmation' => false,
            'allow_negative_stock' => false,
            'default_prep_time_minutes' => 15,
        ]);

        $general->updateSchedule([
            'days' => [
                ['weekday' => 1, 'is_open' => true, 'open_time' => '12:00', 'close_time' => '23:00'],
                ['weekday' => 2, 'is_open' => true, 'open_time' => '12:00', 'close_time' => '23:00'],
                ['weekday' => 3, 'is_open' => true, 'open_time' => '12:00', 'close_time' => '23:00'],
                ['weekday' => 4, 'is_open' => true, 'open_time' => '12:00', 'close_time' => '23:30'],
                ['weekday' => 5, 'is_open' => true, 'open_time' => '12:00', 'close_time' => '00:00'],
                ['weekday' => 6, 'is_open' => true, 'open_time' => '12:00', 'close_time' => '00:00'],
                ['weekday' => 0, 'is_open' => true, 'open_time' => '12:00', 'close_time' => '22:00'],
            ],
        ]);

        $areaIds = [];
        foreach ([
            ['name' => 'Cocina Caliente', 'slug' => 'cocina-caliente', 'color' => 'red'],
            ['name' => 'Cocina Fría', 'slug' => 'cocina-fria', 'color' => 'blue'],
            ['name' => 'Barra', 'slug' => 'barra', 'color' => 'green'],
            ['name' => 'Postres', 'slug' => 'postres', 'color' => 'orange'],
        ] as $area) {
            $existing = PreparationArea::query()->where('slug', $area['slug'])->first();
            $saved = $existing
                ? $kitchen->payload($existing)
                : $kitchen->create([
                    ...$area,
                    'target_time_minutes' => 15,
                    'warning_percent' => 70,
                    'delay_percent' => 100,
                ]);
            $areaIds[$area['slug']] = $saved['id'];
        }

        $zoneIds = [];
        foreach ([
            ['name' => 'Salón Principal', 'description' => 'Área interior junto a la barra'],
            ['name' => 'Terraza', 'description' => 'Mesas al aire libre'],
        ] as $zone) {
            $existing = RestaurantZone::query()->where('name', $zone['name'])->first();
            $saved = $existing
                ? $general->zonePayload($existing)
                : $general->createZone(['name' => $zone['name'], 'description' => $zone['description'], 'is_active' => true]);
            $zoneIds[$zone['name']] = $saved['id'];
        }

        $tables = [
            ['name' => 'M-01', 'zone' => 'Salón Principal', 'seats' => 4, 'shape' => 'square', 'pos_x' => 1, 'pos_y' => 1, 'is_active' => true],
            ['name' => 'M-02', 'zone' => 'Salón Principal', 'seats' => 2, 'shape' => 'round', 'pos_x' => 2, 'pos_y' => 1, 'is_active' => true],
            ['name' => 'M-03', 'zone' => 'Salón Principal', 'seats' => 4, 'shape' => 'square', 'pos_x' => 3, 'pos_y' => 1, 'is_active' => true],
            ['name' => 'M-04', 'zone' => 'Salón Principal', 'seats' => 6, 'shape' => 'square', 'pos_x' => 4, 'pos_y' => 1, 'is_active' => true],
            ['name' => 'M-05', 'zone' => 'Salón Principal', 'seats' => 4, 'shape' => 'round', 'pos_x' => 1, 'pos_y' => 2, 'is_active' => true],
            ['name' => 'M-06', 'zone' => 'Salón Principal', 'seats' => 4, 'shape' => 'square', 'pos_x' => 2, 'pos_y' => 2, 'is_active' => true],
            ['name' => 'M-07', 'zone' => 'Salón Principal', 'seats' => 2, 'shape' => 'round', 'pos_x' => 3, 'pos_y' => 2, 'is_active' => true],
            ['name' => 'M-08', 'zone' => 'Salón Principal', 'seats' => 4, 'shape' => 'square', 'pos_x' => 4, 'pos_y' => 2, 'is_active' => true],
            ['name' => 'M-09', 'zone' => 'Salón Principal', 'seats' => 4, 'shape' => 'square', 'pos_x' => 1, 'pos_y' => 3, 'is_active' => true],
            ['name' => 'M-10', 'zone' => 'Salón Principal', 'seats' => 6, 'shape' => 'square', 'pos_x' => 2, 'pos_y' => 3, 'is_active' => true],
            ['name' => 'M-11', 'zone' => 'Salón Principal', 'seats' => 4, 'shape' => 'round', 'pos_x' => 3, 'pos_y' => 3, 'is_active' => true],
            ['name' => 'M-12', 'zone' => 'Salón Principal', 'seats' => 8, 'shape' => 'square', 'pos_x' => 4, 'pos_y' => 3, 'is_active' => false],
        ];
        foreach ($tables as $table) {
            if (Table::query()->where('name', $table['name'])->exists()) {
                continue;
            }
            $general->createFloorTable([
                'name' => $table['name'],
                'zone_id' => $zoneIds[$table['zone']],
                'seats' => $table['seats'],
                'shape' => $table['shape'],
                'pos_x' => $table['pos_x'],
                'pos_y' => $table['pos_y'],
                'is_active' => $table['is_active'],
            ]);
        }

        $warehouseIds = [];
        foreach ([
            ['name' => 'Almacén Central / Despensa', 'description' => 'Almacén principal para recepción de compras y abarrotes', 'type' => 'GENERAL'],
            ['name' => 'Almacén de Cocina', 'description' => 'Stock de insumos en estaciones de cocina', 'type' => 'COCINA'],
            ['name' => 'Almacén de Barra y Licores', 'description' => 'Bebidas, jarabes y frutas para coctelería', 'type' => 'BAR'],
        ] as $warehouse) {
            $existing = \App\Models\Warehouse::query()->where('name', $warehouse['name'])->first();
            $saved = $existing
                ? $inventory->warehousePayload($existing)
                : $inventory->createWarehouse($warehouse);
            $warehouseIds[$warehouse['name']] = $saved['id'];
        }

        $supplyIds = [];
        foreach ([
            ['key' => 'arroz', 'name' => 'Arroz Superior Extra', 'category' => 'Abarrotes y Condimentos', 'unit' => 'kg', 'current_stock' => 49.5, 'min_stock' => 10, 'avg_cost' => 4.1, 'warehouse' => 'Almacén Central / Despensa'],
            ['key' => 'cebolla', 'name' => 'Cebolla Roja', 'category' => 'Verduras y Hortalizas', 'unit' => 'kg', 'current_stock' => 39.42, 'min_stock' => 8, 'avg_cost' => 3.2, 'warehouse' => 'Almacén de Cocina'],
            ['key' => 'corvina', 'name' => 'Filete de Corvina Fresca', 'category' => 'Pescados y Mariscos', 'unit' => 'kg', 'current_stock' => 17.46, 'min_stock' => 4, 'avg_cost' => 35, 'warehouse' => 'Almacén de Cocina'],
            ['key' => 'huevos', 'name' => 'Huevos de Granja (Claras)', 'category' => 'Lácteos y Huevos', 'unit' => 'und', 'current_stock' => 120, 'min_stock' => 24, 'avg_cost' => 0.6, 'warehouse' => 'Almacén Central / Despensa'],
            ['key' => 'jarabe', 'name' => 'Jarabe de Goma', 'category' => 'Licores y Bebidas', 'unit' => 'L', 'current_stock' => 15, 'min_stock' => 3, 'avg_cost' => 8, 'warehouse' => 'Almacén de Barra y Licores'],
            ['key' => 'limon', 'name' => 'Limón Sutil Peruano', 'category' => 'Verduras y Hortalizas', 'unit' => 'kg', 'current_stock' => 29.7, 'min_stock' => 6, 'avg_cost' => 5.5, 'warehouse' => 'Almacén de Cocina'],
            ['key' => 'lomo', 'name' => 'Lomo Fino de Res', 'category' => 'Carnes y Aves', 'unit' => 'kg', 'current_stock' => 24, 'min_stock' => 5, 'avg_cost' => 42, 'warehouse' => 'Almacén de Cocina'],
            ['key' => 'papa', 'name' => 'Papa Amarilla / Canchán', 'category' => 'Verduras y Hortalizas', 'unit' => 'kg', 'current_stock' => 59.25, 'min_stock' => 15, 'avg_cost' => 2.5, 'warehouse' => 'Almacén Central / Despensa'],
            ['key' => 'pisco', 'name' => 'Pisco Quebranta 42°', 'category' => 'Licores y Bebidas', 'unit' => 'L', 'current_stock' => 20, 'min_stock' => 4, 'avg_cost' => 38, 'warehouse' => 'Almacén de Barra y Licores'],
            ['key' => 'soya', 'name' => 'Salsa de Soya (Sillau)', 'category' => 'Abarrotes y Condimentos', 'unit' => 'L', 'current_stock' => 14.85, 'min_stock' => 3, 'avg_cost' => 12, 'warehouse' => 'Almacén Central / Despensa'],
            ['key' => 'tomate', 'name' => 'Tomate Italiano', 'category' => 'Verduras y Hortalizas', 'unit' => 'kg', 'current_stock' => 19.75, 'min_stock' => 5, 'avg_cost' => 3.8, 'warehouse' => 'Almacén de Cocina'],
        ] as $supply) {
            $existing = \App\Models\Ingredient::query()->where('name', $supply['name'])->first();
            $saved = $existing
                ? $inventory->supplyPayload($existing)
                : $inventory->createSupply([
                    'name' => $supply['name'],
                    'category' => $supply['category'],
                    'unit' => $supply['unit'],
                    'current_stock' => $supply['current_stock'],
                    'min_stock' => $supply['min_stock'],
                    'avg_cost' => $supply['avg_cost'],
                    'warehouse_id' => $warehouseIds[$supply['warehouse']],
                ]);
            $supplyIds[$supply['key']] = $saved['id'];
        }

        $menu = [
            [
                'name' => 'Lomo Saltado Criollo Tradicional',
                'category' => 'Platos Fuertes / Fondos',
                'area' => 'cocina-caliente',
                'sale_price' => 48,
                'cost' => 18.5,
                'time_minutes' => 15,
                'description' => 'Lomo de res salteado con cebolla, tomate y papas fritas.',
                'modifiers' => ['Término de Cocción', 'Acompañamiento Extra'],
                'allergens' => ['Bean Soya'],
                'recipe' => [['lomo', 0.18], ['cebolla', 0.08], ['tomate', 0.08], ['papa', 0.2], ['arroz', 0.15], ['soya', 0.03]],
            ],
            [
                'name' => 'Ceviche Clásico de Corvina',
                'category' => 'Entradas y Piques',
                'area' => 'cocina-fria',
                'sale_price' => 42,
                'cost' => 16,
                'time_minutes' => 12,
                'description' => 'Corvina marinada en limón sutil con cebolla y ají.',
                'modifiers' => ['Nivel de Picante', 'Restricciones de Ingredientes'],
                'allergens' => ['Fish Pescado'],
                'recipe' => [['corvina', 0.25], ['limon', 0.12], ['cebolla', 0.06]],
            ],
            [
                'name' => 'Pisco Sour Clásico (Catedral)',
                'category' => 'Bebidas y Coctelería',
                'area' => 'barra',
                'sale_price' => 28,
                'cost' => 8,
                'time_minutes' => 5,
                'description' => 'Pisco quebranta, jarabe de goma, limón y clara de huevo.',
                'modifiers' => [],
                'allergens' => ['Egg Huevo'],
                'recipe' => [['pisco', 0.06], ['jarabe', 0.03], ['limon', 0.04], ['huevos', 1]],
            ],
            [
                'name' => 'Limonada Natural Fría (1 Litro)',
                'category' => 'Bebidas y Coctelería',
                'area' => 'barra',
                'sale_price' => 18,
                'cost' => 3.5,
                'time_minutes' => 5,
                'description' => 'Limonada natural preparada al momento.',
                'modifiers' => [],
                'allergens' => [],
                'recipe' => [['limon', 0.2], ['jarabe', 0.05]],
            ],
            [
                'name' => 'Ají de Gallina Norteño',
                'category' => 'Platos Fuertes / Fondos',
                'area' => 'cocina-caliente',
                'sale_price' => 36,
                'cost' => 12,
                'time_minutes' => 18,
                'description' => 'Pechuga deshilachada en crema de ají amarillo.',
                'modifiers' => ['Restricciones de Ingredientes'],
                'allergens' => ['Milk Lácteos', 'Wheat Gluten'],
                'recipe' => [['papa', 0.2], ['cebolla', 0.06], ['huevos', 1], ['arroz', 0.12], ['limon', 0.03]],
            ],
            [
                'name' => 'Anticuchos de Corazón',
                'category' => 'Entradas y Piques',
                'area' => 'cocina-caliente',
                'sale_price' => 28,
                'cost' => 9,
                'time_minutes' => 12,
                'description' => 'Brochetas de corazón a la parrilla con papa y choclo.',
                'modifiers' => ['Nivel de Picante', 'Acompañamiento Extra'],
                'allergens' => [],
                'recipe' => [['lomo', 0.16], ['cebolla', 0.04], ['papa', 0.15], ['limon', 0.03]],
            ],
            [
                'name' => 'Causa Limeña de Pollo',
                'category' => 'Entradas y Piques',
                'area' => 'cocina-fria',
                'sale_price' => 24,
                'cost' => 8,
                'time_minutes' => 10,
                'description' => 'Papa amarilla, ají amarillo y relleno de pollo.',
                'modifiers' => ['Restricciones de Ingredientes'],
                'allergens' => ['Egg Huevo'],
                'recipe' => [['papa', 0.25], ['huevos', 1], ['limon', 0.04], ['cebolla', 0.04]],
            ],
            [
                'name' => 'Arroz con Mariscos',
                'category' => 'Platos Fuertes / Fondos',
                'area' => 'cocina-caliente',
                'sale_price' => 46,
                'cost' => 18,
                'time_minutes' => 20,
                'description' => 'Arroz marinero con mix de mariscos y culantro.',
                'modifiers' => ['Nivel de Picante'],
                'allergens' => ['Shell Mariscos', 'Fish Pescado'],
                'recipe' => [['arroz', 0.18], ['corvina', 0.15], ['cebolla', 0.06], ['tomate', 0.05], ['limon', 0.04], ['papa', 0.08], ['soya', 0.02]],
            ],
            [
                'name' => 'Chicha Morada',
                'category' => 'Bebidas y Coctelería',
                'area' => 'barra',
                'sale_price' => 10,
                'cost' => 2,
                'time_minutes' => 3,
                'description' => 'Refresco de maíz morado con piña y especias.',
                'modifiers' => [],
                'allergens' => [],
                'recipe' => [['limon', 0.05], ['jarabe', 0.04], ['arroz', 0.02]],
            ],
            [
                'name' => 'Suspiro Limeño',
                'category' => 'Postres',
                'area' => 'postres',
                'sale_price' => 16,
                'cost' => 4.5,
                'time_minutes' => 8,
                'description' => 'Manjar blanco con merengue de oporto.',
                'modifiers' => [],
                'allergens' => ['Milk Lácteos', 'Egg Huevo'],
                'recipe' => [['huevos', 2], ['jarabe', 0.03], ['pisco', 0.01]],
            ],
            [
                'name' => 'Papa a la Huancaína',
                'category' => 'Entradas y Piques',
                'area' => 'cocina-fria',
                'sale_price' => 18,
                'cost' => 5,
                'time_minutes' => 8,
                'description' => 'Papa sancochada con crema de ají amarillo.',
                'modifiers' => ['Restricciones de Ingredientes'],
                'allergens' => ['Milk Lácteos', 'Egg Huevo'],
                'recipe' => [['papa', 0.3], ['huevos', 1], ['limon', 0.03], ['cebolla', 0.03]],
            ],
            [
                'name' => 'Lomo Saltado',
                'category' => 'Platos Fuertes / Fondos',
                'area' => 'cocina-caliente',
                'sale_price' => 38,
                'cost' => 16,
                'time_minutes' => 15,
                'description' => 'Lomo salteado con cebolla, tomate, papas y arroz.',
                'modifiers' => ['Término de Cocción', 'Acompañamiento Extra', 'Restricciones de Ingredientes'],
                'allergens' => ['Bean Soya'],
                'recipe' => [['lomo', 0.16], ['cebolla', 0.07], ['tomate', 0.07], ['papa', 0.18], ['arroz', 0.12], ['soya', 0.025]],
            ],
        ];

        foreach ($menu as $dish) {
            if (Product::query()->where('name', $dish['name'])->exists()) {
                continue;
            }
            $dishes->create([
                'name' => $dish['name'],
                'slug' => '',
                'category' => $dish['category'],
                'kitchen_area_id' => $areaIds[$dish['area']],
                'sale_price' => $dish['sale_price'],
                'cost' => $dish['cost'],
                'time_minutes' => $dish['time_minutes'],
                'description' => $dish['description'],
                'modifiers' => $dish['modifiers'],
                'allergens' => $dish['allergens'],
                'recipe_items' => array_map(
                    fn (array $line): array => ['supply_id' => $supplyIds[$line[0]], 'quantity' => $line[1]],
                    $dish['recipe'],
                ),
            ]);
        }

        foreach ([
            ['name' => 'Efectivo (Caja)', 'description' => 'Caja Física', 'requires_reference' => false, 'allows_change' => true, 'is_active' => true],
            ['name' => 'Tarjeta Visa', 'description' => 'Pasarela / POS', 'requires_reference' => true, 'allows_change' => false, 'is_active' => true],
            ['name' => 'Tarjeta Mastercard', 'description' => 'Pasarela / POS', 'requires_reference' => true, 'allows_change' => false, 'is_active' => true],
            ['name' => 'Yape (Digital)', 'description' => 'Billetera Digital', 'requires_reference' => true, 'allows_change' => false, 'is_active' => true],
            ['name' => 'Plin (Digital)', 'description' => 'Billetera Digital', 'requires_reference' => true, 'allows_change' => false, 'is_active' => false],
        ] as $method) {
            if (PaymentMethod::query()->where('name', $method['name'])->exists()) {
                continue;
            }
            $payments->createMethod($method);
        }

        $payments->updateTaxes([
            'igv_percent' => 18,
            'include_tax_in_prices' => true,
            'invoice_prefix' => 'B001',
        ]);

        foreach ([
            ['kind' => 'cancellation', 'name' => 'Error al digitar del mesero', 'description' => 'Se ingresó una orden equivocada en comanda', 'requires_note' => false],
            ['kind' => 'cancellation', 'name' => 'El comensal cambió de opinión / pedido', 'description' => 'El comensal decidió cancelar y salir del local', 'requires_note' => false],
            ['kind' => 'cancellation', 'name' => 'Demora excesiva en la preparación', 'description' => 'El pedido superó el tiempo límite de espera', 'requires_note' => true],
            ['kind' => 'cancellation', 'name' => 'Insumo o plato agotado en cocina', 'description' => 'No disponible en cocina al procesar pedido', 'requires_note' => false],
            ['kind' => 'cancellation', 'name' => 'Cortesía o reemplazo administrativo', 'description' => 'Anulación autorizada por supervisor', 'requires_note' => true],
            ['kind' => 'waste', 'name' => 'Insumo vencido / Caducado', 'description' => '', 'requires_note' => false],
            ['kind' => 'waste', 'name' => 'Error de preparación / Quemado / Exceso de sal', 'description' => '', 'requires_note' => true],
            ['kind' => 'waste', 'name' => 'Derrame accidental / Rotura de frasco', 'description' => '', 'requires_note' => false],
            ['kind' => 'waste', 'name' => 'Mal estado al abrir empaque / Dañado por frío', 'description' => '', 'requires_note' => false],
            ['kind' => 'waste', 'name' => 'Ajuste por conteo físico de inventario', 'description' => '', 'requires_note' => true],
        ] as $reason) {
            $exists = $reason['kind'] === 'waste'
                ? WasteReasonModel::query()->where('name', $reason['name'])->exists()
                : CancellationReason::query()->where('name', $reason['name'])->exists();
            if ($exists) {
                continue;
            }
            $reasons->create([...$reason, 'is_active' => true]);
        }

        foreach ([
            ['name' => 'Recibido', 'color' => 'blue', 'flow_order' => 1, 'is_visible' => true],
            ['name' => 'En Preparación', 'color' => 'orange', 'flow_order' => 2, 'is_visible' => true],
            ['name' => 'Listo', 'color' => 'green', 'flow_order' => 3, 'is_visible' => true],
            ['name' => 'Entregado', 'color' => 'slate', 'flow_order' => 4, 'is_visible' => true],
            ['name' => 'Cancelado', 'color' => 'red', 'flow_order' => 5, 'is_visible' => false],
        ] as $status) {
            if (OrderStatus::query()->where('name', $status['name'])->exists()) {
                continue;
            }
            $statuses->create($status);
        }
    }
}
