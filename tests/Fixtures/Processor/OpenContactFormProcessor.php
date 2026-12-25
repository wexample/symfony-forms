<?php

namespace Wexample\SymfonyForms\Tests\Fixtures\Processor;

use Wexample\SymfonyForms\Service\FormProcessor\AbstractFormProcessor;
use Wexample\SymfonyForms\Tests\Fixtures\App\Form\ContactForm;
use Wexample\SymfonyHelpers\Helper\RoleHelper;

/**
 * A contact form anyone may send: it asks for no role.
 */
class OpenContactFormProcessor extends AbstractFormProcessor
{
    public static function getFormClass(): string
    {
        return ContactForm::class;
    }

    public function getRequiredRoles(): array
    {
        return [RoleHelper::PUBLIC_ACCESS];
    }
}
