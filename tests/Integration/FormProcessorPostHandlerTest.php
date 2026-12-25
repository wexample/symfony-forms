<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorAccessGuard;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorPostHandler;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorRegistry;
use Wexample\SymfonyForms\Service\FormProcessor\FormResponsePayloadBuilder;
use Wexample\SymfonyForms\Tests\Fixtures\App\Service\FormProcessor\ContactFormProcessor;

/**
 * The submit address of a form answers for what it was sent: saved when the
 * form was in the request, refused when nothing of it was.
 */
class FormProcessorPostHandlerTest extends KernelTestCase
{
    private const string FORM_NAME = 'contact_form';

    public function testAFormSentToItsAddressIsSaved(): void
    {
        $request = $this->post([self::FORM_NAME => ['name' => 'Ada']]);

        $response = $this->handler($request, saves: true)->handleSubmission(self::FORM_NAME, $request);

        $this->assertSame(204, $response->getStatusCode());
    }

    public function testARequestHoldingNothingOfTheFormIsRefused(): void
    {
        // The fields sent under another name than the form's: it reads none of them.
        $request = $this->post(['contact' => ['name' => 'Ada']]);
        $handler = $this->handler($request, saves: false);

        $this->expectException(BadRequestHttpException::class);

        $handler->handleSubmission(self::FORM_NAME, $request);
    }

    public function testAScriptSendingNothingOfTheFormIsNotToldItIsSaved(): void
    {
        $request = $this->post(['contact' => ['name' => 'Ada']]);
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $handler = $this->handler($request, saves: false);

        $this->expectException(BadRequestHttpException::class);

        $handler->handleSubmission(self::FORM_NAME, $request);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(array $body): Request
    {
        return Request::create('/_forms/submit/' . self::FORM_NAME, 'POST', $body);
    }

    private function handler(Request $request, bool $saves): FormProcessorPostHandler
    {
        self::bootKernel();
        $container = self::getContainer();
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($saves ? $this->once() : $this->never())->method('flush');
        $processor = new ContactFormProcessor($container->get('form.factory'), $requestStack, $container->get('router'));
        $processor->setEntityManager($entityManager);

        // Whoever asks holds the processor's roles.
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(true);

        return new FormProcessorPostHandler(
            new FormProcessorRegistry(
                new ServiceLocator([ContactFormProcessor::class => static fn () => $processor]),
                [],
                [self::FORM_NAME => [ContactFormProcessor::class]]
            ),
            new FormProcessorAccessGuard($checker),
            $container->get(FormResponsePayloadBuilder::class)
        );
    }
}
