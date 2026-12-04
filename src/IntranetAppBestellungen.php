<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen;

use Hwkdo\IntranetAppBase\Data\ManualDefinition;
use Hwkdo\IntranetAppBase\Data\NotificationTypeDefinition;
use Hwkdo\IntranetAppBase\Data\SearchActionDefinition;
use Hwkdo\IntranetAppBase\Interfaces\DashboardWidgetProviderInterface;
use Hwkdo\IntranetAppBase\Interfaces\IntranetAppInterface;
use Hwkdo\IntranetAppBase\Interfaces\ProvidesBackgroundActivitiesInterface;
use Hwkdo\IntranetAppBase\Interfaces\ProvidesDashboardWidgetsInterface;
use Hwkdo\IntranetAppBase\Interfaces\ProvidesManualsInterface;
use Hwkdo\IntranetAppBase\Interfaces\ProvidesNotificationsInterface;
use Hwkdo\IntranetAppBase\Interfaces\ProvidesSearchActionsInterface;
use Hwkdo\IntranetAppBase\Interfaces\ProvidesSearchInterface;
use Hwkdo\IntranetAppBase\Interfaces\ProvidesTasksInterface;
use Hwkdo\IntranetAppBase\Interfaces\SearchSourceInterface;
use Hwkdo\IntranetAppBase\Interfaces\TaskProviderInterface;
use Hwkdo\IntranetAppBestellungen\Background\BestellungenBackgroundActivities;
use Hwkdo\IntranetAppBestellungen\Dashboard\BestellungenDashboardWidgetProvider;
use Hwkdo\IntranetAppBestellungen\Data\AppSettings;
use Hwkdo\IntranetAppBestellungen\Models\IntranetAppBestellungenSettings;
use Hwkdo\IntranetAppBestellungen\Search\BestellungenSearchSource;
use Hwkdo\IntranetAppBestellungen\Support\BestellungenPermissions;
use Hwkdo\IntranetAppBestellungen\Tasks\BestellungAusfuehrenTaskProvider;
use Hwkdo\IntranetAppBestellungen\Tasks\FreigabeAusstehendTaskProvider;
use Hwkdo\IntranetAppBestellungen\Tasks\InterneBestellungAusstehendTaskProvider;
use Illuminate\Support\Collection;

class IntranetAppBestellungen implements IntranetAppInterface, ProvidesBackgroundActivitiesInterface, ProvidesDashboardWidgetsInterface, ProvidesManualsInterface, ProvidesNotificationsInterface, ProvidesSearchActionsInterface, ProvidesSearchInterface, ProvidesTasksInterface
{
    public static function app_name(): string
    {
        return 'Bestellungen';
    }

    public static function app_icon(): string
    {
        return 'shopping-cart';
    }

    public static function identifier(): string
    {
        return 'bestellungen';
    }

    public static function roles_admin(): Collection
    {
        return collect(config('intranet-app-bestellungen.roles.admin'));
    }

    public static function roles_user(): Collection
    {
        return collect(config('intranet-app-bestellungen.roles.user'));
    }

    public static function userSettingsClass(): ?string
    {
        return null;
    }

    public static function appSettingsClass(): ?string
    {
        return AppSettings::class;
    }

    public static function mcpServers(): array
    {
        return [];
    }

    /**
     * @return array<class-string<TaskProviderInterface>>
     */
    public static function taskProviders(): array
    {
        return [
            FreigabeAusstehendTaskProvider::class,
            BestellungAusfuehrenTaskProvider::class,
            InterneBestellungAusstehendTaskProvider::class,
        ];
    }

    /**
     * @return array<class-string<DashboardWidgetProviderInterface>>
     */
    public static function dashboardWidgetProviders(): array
    {
        return [
            BestellungenDashboardWidgetProvider::class,
        ];
    }

    public static function notificationTypes(): array
    {
        return [
            new NotificationTypeDefinition(
                key: 'bestellungen.order_approved',
                label: 'Bestellung freigegeben',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                description: 'Ihre Bestellung wurde freigegeben und kann bestellt werden.',
                mandatory: true,
                requiredChannels: ['mail'],
            ),
            new NotificationTypeDefinition(
                key: 'bestellungen.order_rejected',
                label: 'Bestellung abgelehnt',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                description: 'Ihre Bestellung wurde abgelehnt.',
                mandatory: false,
                defaultEnabled: true,
                defaultChannels: ['inbox', 'mail'],
            ),
            new NotificationTypeDefinition(
                key: 'bestellungen.pending_approval',
                label: 'Bestellung zur Freigabe',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                description: 'Ihnen wurde eine Bestellung zur Freigabe zugewiesen.',
                mandatory: true,
                defaultChannels: ['inbox', 'mail'],
                requiredChannels: ['mail'],
            ),
            new NotificationTypeDefinition(
                key: 'bestellungen.ordered',
                label: 'Bestellung bestellt',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                description: 'Ihre interne Bestellung wurde bestellt.',
                mandatory: false,
                defaultEnabled: true,
                defaultChannels: ['inbox', 'mail'],
            ),
            new NotificationTypeDefinition(
                key: 'bestellungen.ready_to_order',
                label: 'Interne Bestellung ausführen',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                description: 'Eine interne Bestellung wurde freigegeben und kann von Ihnen bestellt werden.',
                mandatory: true,
                defaultChannels: ['inbox', 'mail'],
                requiredChannels: ['mail'],
            ),
            new NotificationTypeDefinition(
                key: 'bestellungen.supplier_cache_updated',
                label: 'Lieferanten-Cache aktualisiert',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                description: 'Das Rechnungswesen hat den Lieferanten-Cache nach Ihrer Meldung aktualisiert.',
                mandatory: true,
                defaultChannels: ['inbox', 'mail'],
                requiredChannels: ['inbox', 'mail'],
            ),
        ];
    }

    public static function searchActions(): array
    {
        $actions = [
            new SearchActionDefinition(
                key: 'bestellungen.create',
                title: 'Neue Bestellung',
                keywords: ['neue bestellung', 'bestellung erstellen', 'bestellung', 'bestellen'],
                routeName: 'apps.bestellungen.erstellen',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                icon: self::app_icon(),
                permission: 'see-app-bestellungen',
                subtitle: self::app_name(),
                sort: 100,
            ),
            new SearchActionDefinition(
                key: 'bestellungen.kassenbon',
                title: 'Kassenbon erfassen',
                keywords: ['kassenbon', 'nachträgliche bestellung', 'nachtraegliche bestellung', 'ersatzteil', 'baumarkt'],
                routeName: 'apps.bestellungen.erstellen.nachtraeglich',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                icon: 'receipt-percent',
                permission: 'see-app-bestellungen',
                subtitle: self::app_name(),
                sort: 105,
            ),
            new SearchActionDefinition(
                key: 'bestellungen.search',
                title: 'Bestellungen suchen',
                keywords: ['bestellung suchen', 'bestellungen suchen', 'ben suchen', 'suche bestellung'],
                routeName: 'apps.bestellungen.search',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                icon: 'magnifying-glass',
                permission: 'see-app-bestellungen',
                subtitle: self::app_name(),
                sort: 110,
            ),
            new SearchActionDefinition(
                key: 'bestellungen.statistiken',
                title: 'Bestellstatistiken',
                keywords: ['statistik', 'statistiken', 'auswertung', 'bestellungen statistik', 'summe bestellungen'],
                routeName: 'apps.bestellungen.statistiken',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                icon: 'chart-bar',
                permission: BestellungenPermissions::STATISTIKEN,
                subtitle: self::app_name(),
                sort: 115,
            ),
        ];

        if (! IntranetAppBestellungenSettings::resolvedAppSettings()->bestelltypNachtraeglichAktiv) {
            $actions = array_values(array_filter(
                $actions,
                fn (SearchActionDefinition $action): bool => $action->key !== 'bestellungen.kassenbon',
            ));
        }

        return $actions;
    }

    /**
     * @return list<class-string<SearchSourceInterface>>
     */
    public static function searchSources(): array
    {
        return [
            BestellungenSearchSource::class,
        ];
    }

    public static function backgroundActivities(): array
    {
        return BestellungenBackgroundActivities::definitions();
    }

    /**
     * @return list<ManualDefinition>
     */
    public static function manuals(): array
    {
        return [
            new ManualDefinition(
                key: 'bestellungen.alte-bestellungen',
                title: 'Alte Bestellungen übernehmen',
                description: 'Eigene abgeschlossene Bestellungen aus dem bisherigen Intranet suchen, einzeln importieren und als Vorlage wiederholen.',
                group: 'app',
                appIdentifier: self::identifier(),
                appName: self::app_name(),
                contentView: 'intranet-app-bestellungen::manuals.alte-bestellungen.index',
                sort: 100,
                isPrimary: true,
            ),
        ];
    }
}
