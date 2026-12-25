<?php

declare(strict_types=1);

namespace PelicanProvisioner\Observers;

use App\Models\ActivityLog;
use Illuminate\Support\Collection;
use PelicanProvisioner\Domain\QuotaHistory;
use PelicanProvisioner\Domain\ServerHistory;
use PelicanProvisioner\Services\MemoryUnit;

/**
 * Puts the words in a quota entry into the language of whoever reads it, and adds the units to the sizes in a server entry. The panel only fills stored values into the translated sentence, so this happens when the entry is loaded. The stored row does not change.
 */
class FormatProvisionerHistory
{
    public function retrieved(ActivityLog $entry): void
    {
        $event = $entry->getAttributes()['event'] ?? null;

        $server = in_array($event, ServerHistory::SIZE_EVENTS, true);

        if (!$server && !in_array($event, [QuotaHistory::EVENT, QuotaHistory::REMOVED_EVENT, QuotaHistory::ACCESS_EVENT], true)) {
            return;
        }

        // The client API reads the same properties, and a script there expects the plain number.
        if ($server && request()->is('api/*')) {
            return;
        }

        $properties = $entry->properties;

        if (!$properties instanceof Collection) {
            return;
        }

        $translate = fn (string $key): string => trans('pelican-provisioner::strings.'.$key);

        $entry->properties = collect($server
            ? ServerHistory::readable($properties->all(), $translate('history_unlimited'), ' '.MemoryUnit::name())
            : QuotaHistory::translate($properties->all(), $translate));
        $entry->syncOriginalAttribute('properties');
    }
}
