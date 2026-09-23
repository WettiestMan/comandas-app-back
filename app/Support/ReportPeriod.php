<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

class ReportPeriod
{
    public function __construct(
        public readonly string $preset,
        public readonly string $timezone,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly CarbonImmutable $previousFrom,
        public readonly CarbonImmutable $previousTo,
        public readonly string $label,
        public readonly string $previousLabel,
        public readonly bool $incomplete,
        public readonly string $incompleteReason,
        public readonly string $grain,
        public readonly bool $compare,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromInput(array $input, string $timezone): self
    {
        $preset = (string) ($input['preset'] ?? 'today');
        $compare = filter_var($input['compare'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $now = CarbonImmutable::now($timezone);

        return match ($preset) {
            'today' => self::bounded(
                $preset,
                $timezone,
                $now->startOfDay(),
                $now,
                $compare,
                true,
                'El día aún no termina. La comparación usa un intervalo equivalente inmediatamente anterior.',
            ),
            'yesterday' => self::fullDay($preset, $timezone, $now->subDay()->startOfDay(), $compare),
            'last_7_days' => self::bounded(
                $preset,
                $timezone,
                $now->subDays(6)->startOfDay(),
                $now,
                $compare,
                true,
                'El período incluye el día en curso. La comparación usa un intervalo equivalente inmediatamente anterior.',
            ),
            'this_month' => self::bounded(
                $preset,
                $timezone,
                $now->startOfMonth(),
                $now,
                $compare,
                $now->day < $now->daysInMonth,
                $now->day < $now->daysInMonth
                    ? 'El mes aún no termina. La comparación usa el mismo número de días del mes anterior.'
                    : '',
            ),
            'custom' => self::custom($input, $timezone, $now, $compare),
            default => throw new InvalidArgumentException('El período seleccionado no es válido.'),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function custom(array $input, string $timezone, CarbonImmutable $now, bool $compare): self
    {
        $fromRaw = $input['from'] ?? null;
        $toRaw = $input['to'] ?? null;
        if (! is_string($fromRaw) || ! is_string($toRaw) || $fromRaw === '' || $toRaw === '') {
            throw new InvalidArgumentException('El rango personalizado requiere fecha inicial y final.');
        }

        $from = CarbonImmutable::parse($fromRaw, $timezone)->startOfDay();
        $to = CarbonImmutable::parse($toRaw, $timezone)->endOfDay();
        if ($to->lt($from)) {
            throw new InvalidArgumentException('La fecha final debe ser posterior o igual a la inicial.');
        }
        if ($from->diffInDays($to) > 366) {
            throw new InvalidArgumentException('El rango no puede superar 366 días.');
        }

        $incomplete = $to->gt($now);
        $end = $incomplete ? $now : $to;

        return self::bounded(
            'custom',
            $timezone,
            $from,
            $end,
            $compare,
            $incomplete,
            $incomplete ? 'El rango incluye horas futuras; el corte usa la hora actual del negocio.' : '',
        );
    }

    private static function fullDay(string $preset, string $timezone, CarbonImmutable $start, bool $compare): self
    {
        return self::bounded($preset, $timezone, $start, $start->endOfDay(), $compare, false, '');
    }

    private static function bounded(
        string $preset,
        string $timezone,
        CarbonImmutable $from,
        CarbonImmutable $to,
        bool $compare,
        bool $incomplete,
        string $incompleteReason,
    ): self {
        $seconds = max(1, $to->timestamp - $from->timestamp);
        $previousTo = $from->subSecond();
        $previousFrom = $previousTo->subSeconds($seconds - 1);

        $grain = $from->isSameDay($to) ? 'hour' : 'date';

        return new self(
            preset: $preset,
            timezone: $timezone,
            from: $from,
            to: $to,
            previousFrom: $previousFrom,
            previousTo: $previousTo,
            label: self::formatRange($from, $to),
            previousLabel: self::formatRange($previousFrom, $previousTo),
            incomplete: $incomplete,
            incompleteReason: $incompleteReason,
            grain: $grain,
            compare: $compare,
        );
    }

    private static function formatRange(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $formatter = 'd/m/Y H:i';
        if ($from->isSameDay($to) && $from->hour === 0 && $from->minute === 0 && $to->hour === 23 && $to->minute === 59) {
            return $from->locale('es')->isoFormat('dddd D [de] MMMM YYYY');
        }

        return $from->format($formatter).' – '.$to->format($formatter);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'preset' => $this->preset,
            'timezone' => $this->timezone,
            'from' => $this->from->toIso8601String(),
            'to' => $this->to->toIso8601String(),
            'previous_from' => $this->previousFrom->toIso8601String(),
            'previous_to' => $this->previousTo->toIso8601String(),
            'label' => $this->label,
            'previous_label' => $this->previousLabel,
            'incomplete' => $this->incomplete,
            'incomplete_reason' => $this->incompleteReason !== '' ? $this->incompleteReason : null,
            'grain' => $this->grain,
            'compare' => $this->compare,
        ];
    }

    public function utcFrom(): CarbonImmutable
    {
        return $this->from->utc();
    }

    public function utcTo(): CarbonImmutable
    {
        return $this->to->utc();
    }

    public function previousUtcFrom(): CarbonImmutable
    {
        return $this->previousFrom->utc();
    }

    public function previousUtcTo(): CarbonImmutable
    {
        return $this->previousTo->utc();
    }
}
