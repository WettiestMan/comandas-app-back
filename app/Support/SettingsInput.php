<?php

namespace App\Support;

use Illuminate\Http\Request;

final class SettingsInput
{
    /**
     * @return array<string, string>
     */
    public static function aliases(): array
    {
        return [
            'commercialName' => 'commercial_name',
            'legalName' => 'legal_name',
            'taxId' => 'tax_id',
            'currencySymbol' => 'currency_symbol',
            'serviceChargePercent' => 'service_charge_percent',
            'applyServiceChargeToAllAccounts' => 'apply_service_charge_to_all_accounts',
            'isPrimary' => 'is_primary',
            'targetTimeMinutes' => 'target_time_minutes',
            'warningPercent' => 'warning_percent',
            'delayPercent' => 'delay_percent',
            'kitchenAreaId' => 'kitchen_area_id',
            'salePrice' => 'sale_price',
            'timeMinutes' => 'time_minutes',
            'currentStock' => 'current_stock',
            'minStock' => 'min_stock',
            'avgCost' => 'avg_cost',
            'warehouseId' => 'warehouse_id',
            'requiresReference' => 'requires_reference',
            'allowsChange' => 'allows_change',
            'isActive' => 'is_active',
            'igvPercent' => 'igv_percent',
            'includeTaxInPrices' => 'include_tax_in_prices',
            'invoicePrefix' => 'invoice_prefix',
            'requiresNote' => 'requires_note',
            'flowOrder' => 'flow_order',
            'isVisible' => 'is_visible',
            'pageSize' => 'page_size',
            'sortBy' => 'sort_by',
            'sortDir' => 'sort_dir',
            'systemOnline' => 'system_online',
            'autoPrintKitchenTickets' => 'auto_print_kitchen_tickets',
            'requireWaiterConfirmation' => 'require_waiter_confirmation',
            'allowNegativeStock' => 'allow_negative_stock',
            'defaultPrepTimeMinutes' => 'default_prep_time_minutes',
            'zoneId' => 'zone_id',
            'posX' => 'pos_x',
            'posY' => 'pos_y',
            'recipeItems' => 'recipe_items',
            'supplyId' => 'supply_id',
            'roleIds' => 'role_ids',
            'permissionIds' => 'permission_ids',
            'isSystem' => 'is_system',
            'userCount' => 'user_count',
            'roleCount' => 'role_count',
            'isOpen' => 'is_open',
            'openTime' => 'open_time',
            'closeTime' => 'close_time',
            'zoneCount' => 'zone_count',
            'warehouseCount' => 'warehouse_count',
            'itemCount' => 'item_count',
            'sessionId' => 'session_id',
            'currentSessionId' => 'current_session_id',
            'dinerCount' => 'diner_count',
            'waiterId' => 'waiter_id',
            'waiterName' => 'waiter_name',
            'accountId' => 'account_id',
            'productId' => 'product_id',
            'allergenIds' => 'allergen_ids',
            'allergenAcknowledged' => 'allergen_acknowledged',
            'assignedDinerIds' => 'assigned_diner_ids',
            'orderItemId' => 'order_item_id',
            'reasonId' => 'reason_id',
            'groupId' => 'group_id',
            'optionId' => 'option_id',
            'removedIngredients' => 'removed_ingredients',
            'paymentMethodId' => 'payment_method_id',
            'receivedAmount' => 'received_amount',
            'idempotencyKey' => 'idempotency_key',
            'paymentRequestId' => 'payment_request_id',
        ];
    }

    public static function mergeCamelCase(Request $request): void
    {
        $normalized = self::normalizeArray($request->all());
        if ($normalized !== $request->all()) {
            $request->merge($normalized);
        }
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function normalizeArray(array $value): array
    {
        if (array_is_list($value)) {
            return array_map(
                fn (mixed $item): mixed => is_array($item) ? self::normalizeArray($item) : $item,
                $value,
            );
        }

        $out = [];
        foreach ($value as $key => $item) {
            $normalizedItem = is_array($item) ? self::normalizeArray($item) : $item;
            $snake = is_string($key) ? (self::aliases()[$key] ?? null) : null;
            if (is_string($snake) && ! array_key_exists($snake, $value) && ! array_key_exists($snake, $out)) {
                $out[$snake] = $normalizedItem;

                continue;
            }

            if (! array_key_exists($key, $out)) {
                $out[$key] = $normalizedItem;
            }
        }

        return $out;
    }

    public static function query(Request $request, string $snake, mixed $default = null): mixed
    {
        $camel = array_search($snake, self::aliases(), true);
        if (is_string($camel) && $request->query($camel) !== null) {
            return $request->query($camel);
        }

        return $request->query($snake, $default);
    }

    public static function page(Request $request, int $default = 1): int
    {
        return max(1, (int) $request->query('page', $default));
    }

    public static function pageSize(Request $request, int $default = 8): int
    {
        $size = (int) self::query($request, 'page_size', $default);

        return max(1, min(100, $size > 0 ? $size : $default));
    }

    public static function sortDir(Request $request, string $default = 'asc'): string
    {
        $dir = strtolower((string) self::query($request, 'sort_dir', $default));

        return in_array($dir, ['asc', 'desc'], true) ? $dir : $default;
    }
}
