<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Notification\NotificationCategory;
use App\Notification\NotificationFamily;
use App\Notification\NotificationMode;
use App\Notification\NotificationPolicy;
use App\Repository\NotificationPolicyRepository;
use App\Service\OperationalSettingsService;

/**
 * Politique de notification RÉELLEMENT appliquée à une famille de l'installation réelle (env `prod`),
 * résolue comme NotificationPolicyResolver : réglage de la famille, sinon réglage général.
 * Ne lit aucune adresse e-mail.
 *
 * @phpstan-type PolicyState array{mode: string, categories_enabled: list<string>, categories_disabled: list<string>, origin: string, module_mode: string|null}
 */
final class NotificationPolicyReader
{
    /** Noms du journal des interventions (`cam-…` = caméras) => famille de notification. */
    public const FAMILIES = [
        'ffp3' => NotificationFamily::Ffp3,
        'n3pp' => NotificationFamily::N3pp,
        'msp1' => NotificationFamily::Msp1,
        'cam-ffp3' => NotificationFamily::GalleryFfp3,
        'cam-n3pp' => NotificationFamily::GalleryN3pp,
        'cam-msp1' => NotificationFamily::GalleryMsp1,
    ];

    public const ORIGIN_OWN = 'propre à la famille';
    public const ORIGIN_GLOBAL = 'réglage général';

    public function __construct(
        private NotificationPolicyRepository $policies,
        private OperationalSettingsService $settings,
    ) {
    }

    /**
     * @return PolicyState
     */
    public function state(NotificationFamily $family): array
    {
        return EnvironmentScope::run('prod', function () use ($family): array {
            $stored = $this->policies->getStoredPolicy($family);
            $policy = $stored ?? NotificationPolicy::fromOperationalSettings($this->settings);
            $active = [];
            foreach (NotificationCategory::cases() as $category) {
                if (!$policy->isCategoryDisabled($category)) {
                    $active[] = $category->value;
                }
            }

            return self::build(
                $policy->mode,
                $active,
                $stored !== null ? self::ORIGIN_OWN : self::ORIGIN_GLOBAL,
                self::moduleMode($family, $this->policies->getFirmwareMailNotif($family))
            );
        });
    }

    /**
     * @param list<string> $active
     * @return PolicyState
     */
    public static function build(NotificationMode $mode, array $active, string $origin, ?string $moduleMode): array
    {
        $all = self::allCategories();

        return [
            'mode' => $mode->value,
            'categories_enabled' => array_values(array_intersect($all, $active)),
            'categories_disabled' => array_values(array_diff($all, $active)),
            'origin' => $origin,
            'module_mode' => $moduleMode,
        ];
    }

    /**
     * @return list<string>
     */
    public static function allCategories(): array
    {
        return array_map(static fn (NotificationCategory $c): string => $c->value, NotificationCategory::cases());
    }

    /**
     * Mode transmis à la carte, interprété comme `n3NotifModeFromString` du firmware (anciennes
     * valeurs « checked » / « unchecked » comprises). La valeur brute ne sort jamais telle quelle.
     * Valeur inconnue, dont l'ancien « false » : les caméras se taisent, les autres cartes envoient tout.
     * null = aucune consigne enregistrée.
     */
    private static function moduleMode(NotificationFamily $family, ?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $value = strtolower($raw);
        $isCamera = in_array($family, [NotificationFamily::GalleryFfp3, NotificationFamily::GalleryN3pp, NotificationFamily::GalleryMsp1], true);
        $unknown = $isCamera ? NotificationMode::None : NotificationMode::Full;

        return match ($value) {
            '', '0', 'unchecked' => NotificationMode::None->value,
            'checked', '1', 'true', 'on', 'oui' => NotificationMode::Full->value,
            default => NotificationMode::fromString($value, $unknown)->value,
        };
    }
}
