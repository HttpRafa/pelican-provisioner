<?php

declare(strict_types=1);

namespace PelicanProvisioner\Observers;

use App\Models\ActivityLog;
use Illuminate\Support\Collection;
use PelicanProvisioner\Domain\QuotaHistory;

/**
 * Puts the words in a quota entry into the language of whoever reads it. The panel only fills stored values into the translated sentence, so this happens when the entry is loaded. The stored row does not change.
 */
class TranslateQuotaHistory
{
    public function retrieved(ActivityLog $entry): void
    {
        $event = $entry->getAttributes()['event'] ?? null;

        if (!in_array($event, [QuotaHistory::EVENT, QuotaHistory::REMOVED_EVENT, QuotaHistory::ACCESS_EVENT], true)) {
            return;
        }

        $properties = $entry->properties;

        if (!$properties instanceof Collection) {
            return;
        }

        $entry->properties = collect(QuotaHistory::translate(
            $properties->all(),
            fn (string $key): string => trans('pelican-provisioner::strings.'.$key),
        ));
        $entry->syncOriginalAttribute('properties');
    }
}
