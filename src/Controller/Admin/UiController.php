<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Composants d’interface (pages de démonstration du thème Vristo). */
#[Route('/admin', name: 'app_admin_', methods: ['GET'])]
final class UiController extends AbstractController
{
    #[Route('/components/tabs', name: 'ui_components_tabs')]
    public function uiComponentsTabs(): Response
    {
        return $this->render('admin/ui-components/tabs.html.twig');
    }

    #[Route('/components/accordions', name: 'ui_components_accordions')]
    public function uiComponentsAccordions(): Response
    {
        return $this->render('admin/ui-components/accordions.html.twig');
    }

    #[Route('/components/modals', name: 'ui_components_modals')]
    public function uiComponentsModals(): Response
    {
        return $this->render('admin/ui-components/modals.html.twig');
    }

    #[Route('/components/cards', name: 'ui_components_cards')]
    public function uiComponentsCards(): Response
    {
        return $this->render('admin/ui-components/cards.html.twig');
    }

    #[Route('/components/carousel', name: 'ui_components_carousel')]
    public function uiComponentsCarousel(): Response
    {
        return $this->render('admin/ui-components/carousel.html.twig');
    }

    #[Route('/components/countdown', name: 'ui_components_countdown')]
    public function uiComponentsCountdown(): Response
    {
        return $this->render('admin/ui-components/countdown.html.twig');
    }

    #[Route('/components/counter', name: 'ui_components_counter')]
    public function uiComponentsCounter(): Response
    {
        return $this->render('admin/ui-components/counter.html.twig');
    }

    #[Route('/components/sweetalert', name: 'ui_components_sweetalert')]
    public function uiComponentsSweetalert(): Response
    {
        return $this->render('admin/ui-components/sweetalert.html.twig');
    }

    #[Route('/components/timeline', name: 'ui_components_timeline')]
    public function uiComponentsTimeline(): Response
    {
        return $this->render('admin/ui-components/timeline.html.twig');
    }

    #[Route('/components/notifications', name: 'ui_components_notifications')]
    public function uiComponentsNotifications(): Response
    {
        return $this->render('admin/ui-components/notifications.html.twig');
    }

    #[Route('/components/media-object', name: 'ui_components_media_object')]
    public function uiComponentsMediaObject(): Response
    {
        return $this->render('admin/ui-components/media-object.html.twig');
    }

    #[Route('/components/list-group', name: 'ui_components_list_group')]
    public function uiComponentsListGroup(): Response
    {
        return $this->render('admin/ui-components/list-group.html.twig');
    }

    #[Route('/components/pricing-table', name: 'ui_components_pricing_table')]
    public function uiComponentsPricingTable(): Response
    {
        return $this->render('admin/ui-components/pricing-table.html.twig');
    }

    #[Route('/components/lightbox', name: 'ui_components_lightbox')]
    public function uiComponentsLightbox(): Response
    {
        return $this->render('admin/ui-components/lightbox.html.twig');
    }

    #[Route('/elements/alerts', name: 'ui_elements_alerts')]
    public function uiElementsAlerts(): Response
    {
        return $this->render('admin/elements/alerts.html.twig');
    }

    #[Route('/elements/avatar', name: 'ui_elements_avatar')]
    public function uiElementsAvatar(): Response
    {
        return $this->render('admin/elements/avatar.html.twig');
    }

    #[Route('/elements/badges', name: 'ui_elements_badges')]
    public function uiElementsBadges(): Response
    {
        return $this->render('admin/elements/badges.html.twig');
    }

    #[Route('/elements/breadcrumbs', name: 'ui_elements_breadcrumbs')]
    public function uiElementsBreadcrumbs(): Response
    {
        return $this->render('admin/elements/breadcrumbs.html.twig');
    }

    #[Route('/elements/buttons', name: 'ui_elements_buttons')]
    public function uiElementsButtons(): Response
    {
        return $this->render('admin/elements/buttons.html.twig');
    }

    #[Route('/elements/buttons-group', name: 'ui_elements_buttons_group')]
    public function uiElementsButtonsGroup(): Response
    {
        return $this->render('admin/elements/buttons-group.html.twig');
    }

    #[Route('/elements/color-library', name: 'ui_elements_color_library')]
    public function uiElementsColorLibrary(): Response
    {
        return $this->render('admin/elements/color-library.html.twig');
    }

    #[Route('/elements/dropdown', name: 'ui_elements_dropdown')]
    public function uiElementsDropdown(): Response
    {
        return $this->render('admin/elements/dropdown.html.twig');
    }

    #[Route('/elements/infobox', name: 'ui_elements_infobox')]
    public function uiElementsInfobox(): Response
    {
        return $this->render('admin/elements/infobox.html.twig');
    }

    #[Route('/elements/jumbotron', name: 'ui_elements_jumbotron')]
    public function uiElementsJumbotron(): Response
    {
        return $this->render('admin/elements/jumbotron.html.twig');
    }

    #[Route('/elements/loader', name: 'ui_elements_loader')]
    public function uiElementsLoader(): Response
    {
        return $this->render('admin/elements/loader.html.twig');
    }

    #[Route('/elements/pagination', name: 'ui_elements_pagination')]
    public function uiElementsPagination(): Response
    {
        return $this->render('admin/elements/pagination.html.twig');
    }

    #[Route('/elements/popovers', name: 'ui_elements_popovers')]
    public function uiElementsPopovers(): Response
    {
        return $this->render('admin/elements/popovers.html.twig');
    }

    #[Route('/elements/progress-bar', name: 'ui_elements_progress_bar')]
    public function uiElementsProgressBar(): Response
    {
        return $this->render('admin/elements/progress-bar.html.twig');
    }

    #[Route('/elements/search', name: 'ui_elements_search')]
    public function uiElementsSearch(): Response
    {
        return $this->render('admin/elements/search.html.twig');
    }

    #[Route('/elements/tooltips', name: 'ui_elements_tooltips')]
    public function uiElementsTooltips(): Response
    {
        return $this->render('admin/elements/tooltips.html.twig');
    }

    #[Route('/elements/treeview', name: 'ui_elements_treeview')]
    public function uiElementsTreeview(): Response
    {
        return $this->render('admin/elements/treeview.html.twig');
    }

    #[Route('/elements/typography', name: 'ui_elements_typography')]
    public function uiElementsTypography(): Response
    {
        return $this->render('admin/elements/typography.html.twig');
    }

    #[Route('/charts', name: 'charts')]
    public function charts(): Response
    {
        return $this->render('admin/charts.html.twig');
    }

    #[Route('/widgets', name: 'widgets')]
    public function widgets(): Response
    {
        return $this->render('admin/widgets.html.twig');
    }

    #[Route('/font-icons', name: 'font_icons')]
    public function fontIcons(): Response
    {
        return $this->render('admin/font-icons.html.twig');
    }

    #[Route('/dragndrop', name: 'drag_and_drop')]
    public function dragAndDrop(): Response
    {
        return $this->render('admin/dragndrop.html.twig');
    }
}
