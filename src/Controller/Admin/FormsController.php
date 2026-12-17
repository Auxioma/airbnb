<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Formulaires (pages de démonstration du thème Vristo). */
#[Route('/admin', name: 'app_admin_', methods: ['GET'])]
final class FormsController extends AbstractController
{
    #[Route('/forms/basic', name: 'forms_basic')]
    public function formsBasic(): Response
    {
        return $this->render('admin/forms/basic.html.twig');
    }

    #[Route('/forms/input-group', name: 'forms_input_group')]
    public function formsInputGroup(): Response
    {
        return $this->render('admin/forms/input-group.html.twig');
    }

    #[Route('/forms/layouts', name: 'forms_layouts')]
    public function formsLayouts(): Response
    {
        return $this->render('admin/forms/layouts.html.twig');
    }

    #[Route('/forms/validation', name: 'forms_validation')]
    public function formsValidation(): Response
    {
        return $this->render('admin/forms/validation.html.twig');
    }

    #[Route('/forms/input-mask', name: 'forms_input_mask')]
    public function formsInputMask(): Response
    {
        return $this->render('admin/forms/input-mask.html.twig');
    }

    #[Route('/forms/checkbox-radio', name: 'forms_checkbox_radio')]
    public function formsCheckboxRadio(): Response
    {
        return $this->render('admin/forms/checkbox-radio.html.twig');
    }

    #[Route('/forms/select2', name: 'forms_select2')]
    public function formsSelect2(): Response
    {
        return $this->render('admin/forms/select2.html.twig');
    }

    #[Route('/forms/touchspin', name: 'forms_touchspin')]
    public function formsTouchspin(): Response
    {
        return $this->render('admin/forms/touchspin.html.twig');
    }

    #[Route('/forms/switches', name: 'forms_switches')]
    public function formsSwitches(): Response
    {
        return $this->render('admin/forms/switches.html.twig');
    }

    #[Route('/forms/wizards', name: 'forms_wizards')]
    public function formsWizards(): Response
    {
        return $this->render('admin/forms/wizards.html.twig');
    }

    #[Route('/forms/file-upload', name: 'forms_file_upload')]
    public function formsFileUpload(): Response
    {
        return $this->render('admin/forms/file-upload.html.twig');
    }

    #[Route('/forms/quill-editor', name: 'forms_quill_editor')]
    public function formsQuillEditor(): Response
    {
        return $this->render('admin/forms/quill-editor.html.twig');
    }

    #[Route('/forms/markdown-editor', name: 'forms_markdown_editor')]
    public function formsMarkdownEditor(): Response
    {
        return $this->render('admin/forms/markdown-editor.html.twig');
    }

    #[Route('/forms/date-picker', name: 'forms_date_picker')]
    public function formsDatePicker(): Response
    {
        return $this->render('admin/forms/date-picker.html.twig');
    }

    #[Route('/forms/clipboard', name: 'forms_clipboard')]
    public function formsClipboard(): Response
    {
        return $this->render('admin/forms/clipboard.html.twig');
    }
}
