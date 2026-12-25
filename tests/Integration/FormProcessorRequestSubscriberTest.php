<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Wexample\SymfonyForms\EventSubscriber\FormProcessorRequestSubscriber;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorAccessGuard;
use Wexample\SymfonyForms\Service\FormProcessor\FormResponsePayloadBuilder;
use Wexample\SymfonyForms\Tests\Fixtures\App\Controller\TwoFormsController;
use Wexample\SymfonyForms\Tests\Fixtures\Processor\AdministeredRecordFormProcessor;
use Wexample\SymfonyForms\Tests\Fixtures\Processor\OpenContactFormProcessor;

/**
 * A page holding two forms asks, of whoever posts to it, the roles of the
 * form that was sent — not those of the other one.
 */
class FormProcessorRequestSubscriberTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testAVisitorSendsTheOpenFormOfAPageHoldingOneForAdministrators(): void
    {
        $event = $this->post(['contact_form' => ['name' => 'Ada']]);

        $this->subscriber($event->getRequest())->onRequest($event);

        $contactForm = FormProcessorRequestSubscriber::getFormFromRequest($event, 'contactForm');
        $this->assertTrue($contactForm->isSubmitted() && $contactForm->isValid());
        // The other form is handed to the page as on any other load.
        $this->assertFalse(FormProcessorRequestSubscriber::getFormFromRequest($event, 'recordForm')->isSubmitted());
    }

    public function testTheFormForAdministratorsIsRefusedToAVisitorSendingIt(): void
    {
        $event = $this->post(['record_form' => ['name' => 'Ada']]);
        $subscriber = $this->subscriber($event->getRequest());

        $this->expectException(AccessDeniedException::class);

        $subscriber->onRequest($event);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(array $body): RequestEvent
    {
        $request = Request::create('/two-forms', 'POST', $body);
        $request->attributes->set('_controller', TwoFormsController::class . '::page');

        return new RequestEvent(static::$kernel, $request, HttpKernelInterface::MAIN_REQUEST);
    }

    private function subscriber(Request $request): FormProcessorRequestSubscriber
    {
        $container = self::getContainer();
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $processors = [];
        foreach ([AdministeredRecordFormProcessor::class, OpenContactFormProcessor::class] as $class) {
            $processor = new $class($container->get('form.factory'), $requestStack, $container->get('router'));
            $processors[$class] = static fn () => $processor;
        }

        // A visitor: no role is held.
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(false);

        return new FormProcessorRequestSubscriber(
            new ServiceLocator($processors),
            new ServiceLocator([]),
            $container->get(FormResponsePayloadBuilder::class),
            new FormProcessorAccessGuard($checker)
        );
    }
}
