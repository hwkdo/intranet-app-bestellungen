<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen;

use Hwkdo\IntranetAppBestellungen\Commands\ImportLegacyBestellungenHistorieCommand;
use Hwkdo\IntranetAppBestellungen\Commands\ImportLegacyOffeneBestellungenCommand;
use Hwkdo\IntranetAppBestellungen\Commands\SyncLieferantenCacheCommand;
use Hwkdo\IntranetAppBestellungen\Commands\SyncLieferantenNutzungCommand;
use Hwkdo\IntranetAppBestellungen\Commands\SyncStammdatenCommand;
use Hwkdo\IntranetAppBestellungen\Models\Aktion;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Hwkdo\IntranetAppBestellungen\Models\Position;
use Hwkdo\IntranetAppBestellungen\Models\Projekt;
use Hwkdo\IntranetAppBestellungen\Observers\AktionSearchObserver;
use Hwkdo\IntranetAppBestellungen\Observers\PositionSearchObserver;
use Hwkdo\IntranetAppBestellungen\Observers\ProjektSearchObserver;
use Hwkdo\IntranetAppBestellungen\Services\BestellungFreigabeCardActionHandler;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class IntranetAppBestellungenServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('intranet-app-bestellungen')
            ->hasConfigFile()
            ->hasViews()
            ->discoversMigrations()
            ->hasCommand(SyncStammdatenCommand::class)
            ->hasCommand(SyncLieferantenCacheCommand::class)
            ->hasCommand(SyncLieferantenNutzungCommand::class)
            ->hasCommand(ImportLegacyOffeneBestellungenCommand::class)
            ->hasCommand(ImportLegacyBestellungenHistorieCommand::class);
    }

    public function register(): void
    {
        parent::register();

        // Composer lädt database/factories erst, wenn das Paket neu veröffentlicht wurde.
        spl_autoload_register(static function (string $class): void {
            $prefix = 'Hwkdo\\IntranetAppBestellungen\\Database\\Factories\\';
            if (! str_starts_with($class, $prefix)) {
                return;
            }

            $path = dirname(__DIR__).'/database/factories/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($path)) {
                require_once $path;
            }
        });
    }

    public function bootingPackage(): void
    {
        Livewire::addNamespace(
            namespace: 'intranet-app-bestellungen',
            classNamespace: 'Hwkdo\\IntranetAppBestellungen\\Livewire',
            classPath: __DIR__.'/Livewire',
            classViewPath: __DIR__.'/../resources/views/livewire',
            viewPath: __DIR__.'/../resources/views/livewire'
        );
    }

    public function boot(): void
    {
        parent::boot();
        $this->app->booted(function (): void {
            Volt::mount(__DIR__.'/../resources/views/livewire');
        });
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');

        Position::observe(PositionSearchObserver::class);
        Aktion::observe(AktionSearchObserver::class);
        Projekt::observe(ProjektSearchObserver::class);

        $this->configureTypesenseIndexSettings();
        $this->registerTeamsAdaptiveCardActionHandlers();
    }

    protected function registerTeamsAdaptiveCardActionHandlers(): void
    {
        $handlers = config('intranet-app-teams-bot.adaptive_card_action_handlers', []);

        if (! is_array($handlers)) {
            $handlers = [];
        }

        $handlers[] = BestellungFreigabeCardActionHandler::class;

        config([
            'intranet-app-teams-bot.adaptive_card_action_handlers' => array_values(array_unique($handlers)),
        ]);
    }

    protected function configureTypesenseIndexSettings(): void
    {
        $modelSettings = Config::get('scout.typesense.model-settings', []);

        $modelSettings[Bestellung::class] = [
            'collection-schema' => [
                'fields' => [
                    ['name' => 'id', 'type' => 'string'],
                    ['name' => 'nummer', 'type' => 'string', 'optional' => true, 'infix' => true],
                    ['name' => 'betreff', 'type' => 'string', 'optional' => true, 'infix' => true],
                    ['name' => 'projekt_name', 'type' => 'string', 'optional' => true, 'infix' => true],
                    ['name' => 'positionen_text', 'type' => 'string', 'optional' => true, 'infix' => true],
                    ['name' => 'status', 'type' => 'string', 'optional' => true],
                    ['name' => 'visible_user_ids', 'type' => 'int64[]', 'optional' => true],
                    ['name' => 'created_at', 'type' => 'int64'],
                ],
                'default_sorting_field' => 'created_at',
            ],
            'search-parameters' => [
                'query_by' => 'nummer,betreff,projekt_name,positionen_text',
                'prefix' => true,
            ],
        ];

        Config::set('scout.typesense.model-settings', $modelSettings);
    }
}
