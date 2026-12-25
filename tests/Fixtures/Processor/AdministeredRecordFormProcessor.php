<?php

namespace Wexample\SymfonyForms\Tests\Fixtures\Processor;

use Wexample\SymfonyForms\Service\FormProcessor\AbstractFormProcessor;
use Wexample\SymfonyForms\Tests\Fixtures\App\Form\RecordForm;

/**
 * A form of records only administrators may send.
 */
class AdministeredRecordFormProcessor extends AbstractFormProcessor
{
    public static function getFormClass(): string
    {
        return RecordForm::class;
    }

    public function getRequiredRoles(): array
    {
        return ['ROLE_ADMIN'];
    }
}
