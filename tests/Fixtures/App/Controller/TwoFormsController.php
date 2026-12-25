<?php

namespace Wexample\SymfonyForms\Tests\Fixtures\App\Controller;

use Wexample\SymfonyForms\Attribute\FormProcessor;
use Wexample\SymfonyForms\Tests\Fixtures\Processor\AdministeredRecordFormProcessor;
use Wexample\SymfonyForms\Tests\Fixtures\Processor\OpenContactFormProcessor;

/**
 * A page holding two forms: one for administrators, declared first, and one
 * anyone may send.
 */
class TwoFormsController
{
    #[FormProcessor(AdministeredRecordFormProcessor::class, 'recordForm')]
    #[FormProcessor(OpenContactFormProcessor::class, 'contactForm')]
    public function page(): void
    {
    }
}
