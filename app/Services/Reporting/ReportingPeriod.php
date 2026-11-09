<?php

namespace App\Services\Reporting;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * An inclusive date range with a human label and the breakdown granularity
 * that suits its length (daily up to ~2 months, monthly beyond).
 */
final readonly class ReportingPeriod
{
    public function __construct(
        public Carbon $from,
        public Carbon $to,
        public string $type,
        public string $label,
    ) {}

    public static function between(Carbon $from, Carbon $to, string $type = 'custom', ?string $label = null): self
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();

        return new self($from, $to, $type, $label ?? $from->format('j M Y').' – '.$to->format('j M Y'));
    }

    public function granularity(): string
    {
        return $this->dayCount() <= 62 ? 'day' : 'month';
    }

    public function dayCount(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /** @return Collection<int, Carbon> */
    public function days(): Collection
    {
        return collect(range(0, $this->dayCount() - 1))->map(fn (int $i) => $this->from->copy()->addDays($i));
    }

    /**
     * Breakdown buckets: key => label.
     *
     * @return Collection<string, string>
     */
    public function buckets(): Collection
    {
        if ($this->granularity() === 'day') {
            return $this->days()->mapWithKeys(fn (Carbon $d) => [$d->toDateString() => $d->format('D j M')]);
        }

        $buckets = collect();
        for ($month = $this->from->copy()->startOfMonth(); $month->lte($this->to); $month->addMonth()) {
            $buckets[$month->format('Y-m')] = $month->format('M Y');
        }

        return $buckets;
    }

    public function bucketKey(Carbon $date): string
    {
        return $this->granularity() === 'day' ? $date->toDateString() : $date->format('Y-m');
    }

    /** @return array<string, string> */
    public function toQuery(): array
    {
        return ['period' => 'custom', 'from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }
}
