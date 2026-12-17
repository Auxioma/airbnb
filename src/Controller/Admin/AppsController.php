<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Applications (pages de démonstration du thème Vristo). */
#[Route('/admin', name: 'app_admin_', methods: ['GET'])]
final class AppsController extends AbstractController
{
    #[Route('/apps/chat', name: 'apps_chat')]
    public function appsChat(): Response
    {
        return $this->render('admin/apps/chat.html.twig');
    }

    #[Route('/apps/mailbox', name: 'apps_mailbox')]
    public function appsMailbox(): Response
    {
        return $this->render('admin/apps/mailbox.html.twig');
    }

    #[Route('/apps/todolist', name: 'apps_todo_list')]
    public function appsTodoList(): Response
    {
        return $this->render('admin/apps/todolist.html.twig');
    }

    #[Route('/apps/notes', name: 'apps_notes')]
    public function appsNotes(): Response
    {
        return $this->render('admin/apps/notes.html.twig');
    }

    #[Route('/apps/scrumboard', name: 'apps_scrumboard')]
    public function appsScrumboard(): Response
    {
        return $this->render('admin/apps/scrumboard.html.twig');
    }

    #[Route('/apps/contacts', name: 'apps_contacts')]
    public function appsContacts(): Response
    {
        return $this->render('admin/apps/contacts.html.twig');
    }

    #[Route('/apps/invoice/list', name: 'apps_invoice_list')]
    public function appsInvoiceList(): Response
    {
        return $this->render('admin/apps/invoice/list.html.twig');
    }

    #[Route('/apps/invoice/add', name: 'apps_invoice_add')]
    public function appsInvoiceAdd(): Response
    {
        return $this->render('admin/apps/invoice/add.html.twig');
    }

    #[Route('/apps/invoice/preview', name: 'apps_invoice_preview')]
    public function appsInvoicePreview(): Response
    {
        return $this->render('admin/apps/invoice/preview.html.twig');
    }

    #[Route('/apps/invoice/edit', name: 'apps_invoice_edit')]
    public function appsInvoiceEdit(): Response
    {
        return $this->render('admin/apps/invoice/edit.html.twig');
    }

    #[Route('/apps/calendar', name: 'apps_calendar')]
    public function appsCalendar(): Response
    {
        return $this->render('admin/apps/calendar.html.twig');
    }
}
