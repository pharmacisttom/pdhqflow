<?php

namespace App\Services;

/**
 * Answers one question: is the configuration needed to write opd.opd + opd.oqueue
 * to HIMPRO 254 confirmed and present? Anything missing keeps "รับเข้าคิว" in
 * manual mode (240 qflow only) and is listed on the readiness screen.
 */
final class HimproWritePolicy
{
    /**
     * NOT NULL columns in opd.opd / opd.oqueue (251 schema snapshot) that are not
     * business values from workflow_plan.md and therefore need a confirmed literal.
     */
    public const REQUIRED_DEFAULTS = [
        'opd' => ['encrypted', 'sendamp', 'sendpro', 'secret'],
        'oqueue' => ['scrqueue', 'lab', 'xray', 'oper_other', 'refer', 'admit', 'drug', 'dent', 'bill', 'death', 'invested', 'encrypted', 'sendamp', 'sendpro'],
    ];

    public const REQUIRED_CODES = ['status', 'oldnew', 'comein', 'typevisit', 'period_morning', 'period_afternoon', 'period_night'];

    // clinic is optional (blank = let screening assign the destination clinic, same
    // as HIMPRO RegNewVisit which inserts clinic=''). roomcode + sendScrRoom are required.
    public const POINT_COLUMNS = ['roomcode', 'send_scr_room'];

    public const ALLOCATORS = ['locked_max_plus_one'];

    /** True only when every release gate for the combined 254 write is open. */
    public function writeEnabled(): bool
    {
        $g = HimproWriteGateway::gates();

        return $g['live'] && $g['write'] && $g['visit_write'] && $g['queue_write'];
    }

    public function allocator(): string
    {
        return (string) config('himpro.write.allocator');
    }

    /** Missing settings shared by every service point. */
    public function missingGlobal(): array
    {
        $g = HimproWriteGateway::gates();
        $m = [];
        if (! $g['live']) {
            $m[] = 'gate.live';
        }
        if (! $g['write']) {
            $m[] = 'gate.write';
        }
        if (! $g['visit_write']) {
            $m[] = 'gate.visit_write';
        }
        if (! $g['queue_write']) {
            $m[] = 'gate.queue_write';
        }
        if (trim((string) $g['facility']) === '') {
            $m[] = 'facility';
        }
        foreach (self::REQUIRED_CODES as $k) {
            if (trim((string) config('himpro.codes.'.$k)) === '') {
                $m[] = 'code.'.$k;
            }
        }
        if (! in_array($this->allocator(), self::ALLOCATORS, true)) {
            $m[] = 'allocator';
        }
        $defaults = config('himpro.write.defaults');
        $defaults = is_array($defaults) ? $defaults : [];
        foreach (self::REQUIRED_DEFAULTS as $table => $cols) {
            foreach ($cols as $c) {
                if (! array_key_exists($c, $defaults[$table] ?? [])) {
                    $m[] = 'default.'.$table.'.'.$c;
                }
            }
        }

        return $m;
    }

    public function missingPoint(object $point): array
    {
        $m = [];
        foreach (self::POINT_COLUMNS as $c) {
            if (trim((string) ($point->$c ?? '')) === '') {
                $m[] = 'mapping.'.$c;
            }
        }

        return $m;
    }

    public function missingFor(object $point): array
    {
        return array_values(array_unique(array_merge($this->missingGlobal(), $this->missingPoint($point))));
    }

    /** Readiness payload for /api/v1/himpro/status. */
    public function report(): array
    {
        $points = \Illuminate\Support\Facades\DB::table('service_points')->orderBy('code')->get(['code', 'name', 'roomcode', 'clinic', 'send_scr_room']);

        return [
            'write_enabled' => $this->writeEnabled(),
            'hn_write_enabled' => HimHnRegistrar::enabled(),
            'missing' => $this->missingGlobal(),
            'allocator' => $this->allocator() ?: null,
            'points' => $points->map(fn ($p) => [
                'code' => $p->code, 'name' => $p->name, 'missing' => $this->missingPoint($p),
            ])->values()->all(),
        ];
    }
}
