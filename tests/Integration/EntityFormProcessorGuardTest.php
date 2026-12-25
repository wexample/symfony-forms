<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Wexample\SymfonyForms\Tests\Fixtures\App\Model\Contact;
use Wexample\SymfonyForms\Tests\Fixtures\App\Service\FormProcessor\ContactFormProcessor;

/**
 * An entity form asks whose entity it is before it reads the submission,
 * whatever road brought it: nothing of another's entity is changed or saved.
 */
class EntityFormProcessorGuardTest extends KernelTestCase
{
    public function testAnothersEntityIsRefusedAtItsOwnSubmitAddress(): void
    {
        [$processor, $anothers] = $this->processorHolding(saves: false);
        $request = $this->post($processor, ['name' => 'Mallory']);
        $request->attributes->set('id', '42');

        try {
            $processor->handleSubmission($request);
            $this->fail('The entity of another was let through.');
        } catch (NotFoundHttpException) {
        }

        $this->assertSame('Ada', $anothers->name);
    }

    public function testAnothersEntityIsRefusedOnThePostOfThePage(): void
    {
        [$processor, $anothers] = $this->processorHolding(saves: false);

        try {
            $processor->handleSubmissionWithData($this->post($processor, ['name' => 'Mallory']), $anothers);
            $this->fail('The entity of another was let through.');
        } catch (NotFoundHttpException) {
        }

        $this->assertSame('Ada', $anothers->name);
    }

    public function testAnothersEntityIsRefusedToACallMadeInCode(): void
    {
        [$processor, $anothers] = $this->processorHolding(saves: false);

        try {
            $processor->submitValuesFor('42', ['name' => 'Mallory']);
            $this->fail('The entity of another was let through.');
        } catch (NotFoundHttpException) {
        }

        $this->assertSame('Ada', $anothers->name);
    }

    public function testOnesOwnEntityIsSaved(): void
    {
        [$processor] = $this->processorHolding(saves: true);
        $own = new Contact();
        $own->name = 'Ada';

        $form = $processor->handleSubmissionWithData($this->post($processor, ['name' => 'Grace']), $own);

        $this->assertTrue($form->isSubmitted() && $form->isValid());
        $this->assertSame('Grace', $own->name);
    }

    /**
     * @return array{ContactFormProcessor, Contact} the processor, and the
     *                                               contact of another its entity manager finds under any id
     */
    private function processorHolding(bool $saves): array
    {
        self::bootKernel();
        $anothers = new Contact();
        $anothers->name = 'Ada';

        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($anothers);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->expects($saves ? $this->once() : $this->never())->method('flush');

        $container = self::getContainer();
        // A contact form whose contacts belong to someone: one of them is not the caller's.
        $processor = new class ($container->get('form.factory'), new RequestStack(), $container->get('router')) extends ContactFormProcessor {
            public ?object $anothers = null;

            protected function assertMayEdit(object $entity): void
            {
                if ($entity === $this->anothers) {
                    throw new NotFoundHttpException();
                }
            }
        };
        $processor->setEntityManager($entityManager);
        $processor->anothers = $anothers;

        return [$processor, $anothers];
    }

    /**
     * @param array<string, mixed> $values
     */
    private function post(ContactFormProcessor $processor, array $values): Request
    {
        return Request::create('/', 'POST', [$processor->createForm(new Contact())->getName() => $values]);
    }
}
