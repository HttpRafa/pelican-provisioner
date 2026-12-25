<?php

declare(strict_types=1);

namespace PelicanProvisioner\Providers;

use App\Enums\HeaderActionPosition;
use App\Enums\HeaderWidgetPosition;
use App\Extensions\BackupAdapter\BackupAdapterService;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\App\Resources\Servers\Pages\ListServers;
use App\Models\Role;
use App\Models\User;
use App\Services\Databases\DatabaseManagementService;
use App\Services\Servers\ServerCreationService;
use App\Services\Servers\ServerDeletionService;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use PelicanProvisioner\Filament\Admin\Resources\Users\RelationManagers\ResourceQuotaRelationManager;
use PelicanProvisioner\Filament\App\Widgets\QuotaOverview;
use PelicanProvisioner\Filament\Components\Actions\CreateServerAction;
use PelicanProvisioner\Models\QuotaBan;
use PelicanProvisioner\Models\ResourceQuota;
use PelicanProvisioner\Observers\RecordQuotaBanHistory;
use PelicanProvisioner\Observers\RecordQuotaHistory;
use PelicanProvisioner\Policies\QuotaBanPolicy;
use PelicanProvisioner\Policies\ResourceQuotaPolicy;
use PelicanProvisioner\Services\PlacementLock;
use PelicanProvisioner\Services\PlacingDaemonServerRepository;
use PelicanProvisioner\Services\QuotaAccess;
use PelicanProvisioner\Services\ServerProvisioner;
use PelicanProvisioner\Services\StrictDaemonServerRepository;
use PelicanProvisioner\Services\UsageQuery;

/**
 * Usage and access are scoped so Octane does not keep them for the next request. The policy is registered here because the panel does not discover plugin policies on its own. Only this plugin's provisioner gets its own node clients, so creating or deleting a server from the admin area behaves as it always did.
 */
class PelicanProvisionerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(UsageQuery::class);
        $this->app->scoped(QuotaAccess::class);
        // The provisioner and its node client must share one instance, because one takes the lock and the other gives it back.
        $this->app->scoped(PlacementLock::class);
        $this->app->when(ServerProvisioner::class)
            ->needs(ServerCreationService::class)
            ->give(fn (Container $app): ServerCreationService => $app->make(ServerCreationService::class, [
                'daemonServerRepository' => $app->make(PlacingDaemonServerRepository::class),
            ]));
        $this->app->when(ServerProvisioner::class)
            ->needs(ServerDeletionService::class)
            ->give(fn (Container $app): ServerDeletionService => new ServerDeletionService(
                $app->make(ConnectionInterface::class),
                $app->make(StrictDaemonServerRepository::class),
                $app->make(DatabaseManagementService::class),
                $app->make(BackupAdapterService::class),
            ));

        Gate::policy(ResourceQuota::class, ResourceQuotaPolicy::class);
        Gate::policy(QuotaBan::class, QuotaBanPolicy::class);

        UserResource::registerCustomRelations(ResourceQuotaRelationManager::class);
        ListServers::registerCustomHeaderWidgets(HeaderWidgetPosition::Before, QuotaOverview::class);
        ListServers::registerCustomHeaderActions(HeaderActionPosition::Before, CreateServerAction::make());
        Role::registerCustomDefaultPermissions('provisionerQuota');
        Role::registerCustomModelIcon('provisionerQuota', 'tabler-cube-plus');
        Role::registerCustomDefaultPermissions('provisionerQuotaBan');
        Role::registerCustomModelIcon('provisionerQuotaBan', 'tabler-ban');
    }

    public function boot(): void
    {
        User::resolveRelationUsing(
            'provisionerQuota',
            fn (User $user) => $user->hasOne(ResourceQuota::class, 'user_id'),
        );

        ResourceQuota::observe(RecordQuotaHistory::class);
        QuotaBan::observe(RecordQuotaBanHistory::class);
        $this->registerQuotaHistoryTranslations();
    }

    /**
     * The panel's component cache keeps this plugin's pages reachable after the plugin was disabled, until the panel starts again. A disabled plugin is still autoloaded, but its provider is not registered.
     */
    public static function isLoaded(): bool
    {
        return app()->providerIsLoaded(self::class);
    }

    private function registerQuotaHistoryTranslations(): void
    {
        $translator = $this->app->make('translator');

        if (!$translator instanceof Translator) {
            return;
        }

        foreach (['en', 'de'] as $locale) {
            $path = dirname(__DIR__, 2)."/lang/{$locale}/activity.php";
            $lines = is_file($path) ? require $path : null;

            if (!is_array($lines)) {
                continue;
            }

            $translator->load('*', 'activity', $locale);
            $flat = [];

            foreach ($lines as $key => $line) {
                if (is_string($key) && is_string($line)) {
                    $flat['activity.'.$key] = $line;
                }
            }

            $translator->addLines($flat, $locale);
        }
    }
}
