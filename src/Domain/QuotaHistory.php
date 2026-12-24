<?php

declare(strict_types=1);

namespace PelicanProvisioner\Domain;

/**
 * The activity entry for a quota change. The actor is named in the sentence, and the missing side of a create or delete is a dash so it is not stored as zero. A limit of 0, and a server limit that is empty, mean unlimited and are written that way, because "0% CPU" or "— servers" would read as none or as a missing quota.
 */
final class QuotaHistory
{
    public const string EVENT = 'user:provisioner.quota';

    public const string REMOVED_EVENT = 'user:provisioner.quota_removed';

    public const string ACCESS_EVENT = 'user:provisioner.quota_access';

    public const string BAN_EVENT = 'user:provisioner.quota_ban';

    public const string UNBAN_EVENT = 'user:provisioner.quota_unban';

    /** Changing one of these writes a limits entry. */
    public const array LIMIT_FIELDS = ['cpu', 'memory', 'disk', 'server_limit'];

    /** Changing one of these writes an access entry, because it decides which eggs and nodes the owner may use. */
    public const array ACCESS_FIELDS = ['egg_mode', 'node_mode', 'allow_all_eggs', 'allowed_egg_ids', 'allowed_node_ids'];

    /** The words an entry stores, and the text each is shown as. An entry is read in other languages than the one it was written in, so it must not store the translated text. */
    private const array WORDS = [
        'unlimited' => 'history_unlimited',
        'inherit' => 'admin.mode_inherit',
        'all_eggs' => 'admin.all_eggs',
        'additive' => 'admin.mode_additive',
        'negative' => 'admin.mode_negative',
        'overwrite' => 'admin.mode_overwrite',
    ];

    /**
     * @return array<string, string>
     */
    public static function properties(?string $actor, ?Quota $before, ?Quota $after, string $unlimited = 'unlimited', string $suffix = ''): array
    {
        return [
            'actor' => self::actor($actor),
            'old_cpu' => self::figure($before, $before?->cpu, $unlimited, '%'),
            'old_memory' => self::figure($before, $before?->memory, $unlimited, $suffix),
            'old_disk' => self::figure($before, $before?->disk, $unlimited, $suffix),
            'old_servers' => self::figure($before, $before?->serverLimit, $unlimited),
            'new_cpu' => self::figure($after, $after?->cpu, $unlimited, '%'),
            'new_memory' => self::figure($after, $after?->memory, $unlimited, $suffix),
            'new_disk' => self::figure($after, $after?->disk, $unlimited, $suffix),
            'new_servers' => self::figure($after, $after?->serverLimit, $unlimited),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function access(?string $actor, string $eggs, string $nodes): array
    {
        return [
            'actor' => self::actor($actor),
            'eggs' => $eggs,
            'nodes' => $nodes,
        ];
    }

    /** @return array<string, string> */
    public static function notice(?string $actor): array
    {
        return [
            'actor' => self::actor($actor),
        ];
    }

    /** A server limit of null and one of 0 are the same limit. */
    public static function limitsDiffer(?Quota $before, ?Quota $after): bool
    {
        $limits = static fn (?Quota $quota): ?array => $quota === null ? null : [$quota->cpu, $quota->memory, $quota->disk, $quota->serverCap()];

        return $limits($before) !== $limits($after);
    }

    /**
     * The parts of an access rule that decide something. A list without a mode, a list under "all eggs", and the "all eggs" switch under another mode do nothing, and neither does the order of a list.
     *
     * @param  list<int>  $ids
     * @return list<mixed>
     */
    public static function effectiveAccess(?AccessMode $mode, array $ids, bool $everyEgg): array
    {
        if ($mode === null) {
            return ['inherit'];
        }

        if ($mode === AccessMode::Overwrite && $everyEgg) {
            return ['all_eggs'];
        }

        sort($ids);

        return [$mode->value, $ids];
    }

    /** An access rule as it is stored, for example "additive (2)". */
    public static function rule(?AccessMode $mode, int $count, bool $everyEgg): string
    {
        if ($mode === null) {
            return 'inherit';
        }

        if ($mode === AccessMode::Overwrite && $everyEgg) {
            return 'all_eggs';
        }

        return $mode->value.' ('.$count.')';
    }

    /**
     * Entries from older versions store the translated text. It matches none of the words and stays as it is.
     *
     * @param  array<array-key, mixed>  $properties
     * @param  callable(string): string  $translate
     * @return array<array-key, mixed>
     */
    public static function translate(array $properties, callable $translate): array
    {
        foreach ($properties as $name => $value) {
            if ($name === 'actor' || !is_string($value) || preg_match('/^([a-z_]+)( \(\d+\))?$/', $value, $matches) !== 1) {
                continue;
            }

            $key = self::WORDS[$matches[1]] ?? null;

            if ($key !== null) {
                $properties[$name] = $translate($key).($matches[2] ?? '');
            }
        }

        return $properties;
    }

    private static function actor(?string $actor): string
    {
        $name = trim(strip_tags($actor ?? ''));
        $name = (string) preg_replace('/\s+/', ' ', $name);

        return $name === '' ? 'system' : $name;
    }

    private static function figure(?Quota $quota, ?int $value, string $unlimited, string $unit = ''): string
    {
        if ($quota === null) {
            return '—';
        }

        return $value === null || $value === 0 ? $unlimited : $value.$unit;
    }
}
