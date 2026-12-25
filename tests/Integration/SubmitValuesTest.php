<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Wexample\SymfonyForms\Tests\Fixtures\App\Model\Contact;
use Wexample\SymfonyForms\Tests\Fixtures\App\Service\FormProcessor\ContactFormProcessor;

/**
 * A submission made in code — an agent's call — goes through the form as a
 * post would, whether or not the application's forms carry a token.
 */
class SubmitValuesTest extends KernelTestCase
{
    public function testASubmissionMadeInCodeIsProcessedWhereFormsCarryNoToken(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        // The fixture application turns the forms' token off: the option does not exist there.
        $this->assertFalse($container->getParameter('form.type_extension.csrf.enabled'));

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');
        $processor = new ContactFormProcessor($container->get('form.factory'), new RequestStack(), $container->get('router'));
        $processor->setEntityManager($entityManager);
        $contact = new Contact();

        $form = $processor->submitValues($contact, ['name' => 'Ada']);

        $this->assertTrue($form->isValid());
        $this->assertSame('Ada', $contact->name);
    }
}
