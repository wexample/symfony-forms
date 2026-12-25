<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Wexample\SymfonyForms\Tests\Fixtures\App\Model\Contact;
use Wexample\SymfonyForms\Tests\Fixtures\App\Service\FormProcessor\ContactFormProcessor;

/**
 * A refused submission leaves nothing on the entity a later flush of the same
 * request could save: the entity is read again as the database has it.
 */
class EntityFormProcessorRefusedTest extends KernelTestCase
{
    public function testAnEntityRefusedByValidationIsReadAgain(): void
    {
        $contact = new Contact();
        $processor = $this->processor($this->entityManagerKnowing($contact, refreshed: true));

        $form = $processor->handleSubmissionWithData($this->post($processor, ['name' => str_repeat('a', 41)]), $contact);

        $this->assertFalse($form->isValid());
    }

    public function testAnEntityRefusedByACheckOfTheProcessorIsReadAgain(): void
    {
        self::bootKernel();
        $contact = new Contact();
        $container = self::getContainer();
        $processor = new class ($container->get('form.factory'), new RequestStack(), $container->get('router')) extends ContactFormProcessor {
            public function onSubmitted(FormInterface $form)
            {
                throw new RuntimeException('Not a draft any more.');
            }
        };
        $processor->setEntityManager($this->entityManagerKnowing($contact, refreshed: true));

        $this->expectException(RuntimeException::class);

        $processor->handleSubmissionWithData($this->post($processor, ['name' => 'Ada']), $contact);
    }

    public function testAnEntitySavedIsLeftAsSaved(): void
    {
        $contact = new Contact();
        $processor = $this->processor($this->entityManagerKnowing($contact, refreshed: false));

        $form = $processor->handleSubmissionWithData($this->post($processor, ['name' => 'Ada']), $contact);

        $this->assertTrue($form->isValid());
        $this->assertSame('Ada', $contact->name);
    }

    public function testANewEntityRefusedHasNothingToGoBackTo(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('isOpen')->willReturn(true);
        $entityManager->method('contains')->willReturn(false);
        $entityManager->expects($this->never())->method('refresh');

        $processor = $this->processor($entityManager);
        $form = $processor->handleSubmissionWithData($this->post($processor, ['name' => str_repeat('a', 41)]), new Contact());

        $this->assertFalse($form->isValid());
    }

    /**
     * @param array<string, mixed> $values
     */
    private function post(ContactFormProcessor $processor, array $values): Request
    {
        return Request::create('/', 'POST', [$processor->createForm(new Contact())->getName() => $values]);
    }

    private function entityManagerKnowing(Contact $contact, bool $refreshed): EntityManagerInterface
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('isOpen')->willReturn(true);
        $entityManager->method('contains')->willReturn(true);
        $entityManager->expects($refreshed ? $this->once() : $this->never())->method('refresh')->with($this->identicalTo($contact));

        return $entityManager;
    }

    private function processor(EntityManagerInterface $entityManager): ContactFormProcessor
    {
        self::bootKernel();
        $container = self::getContainer();
        $processor = new ContactFormProcessor($container->get('form.factory'), new RequestStack(), $container->get('router'));
        $processor->setEntityManager($entityManager);

        return $processor;
    }
}
