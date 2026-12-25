<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Wexample\SymfonyForms\Tests\Fixtures\App\Service\FormProcessor\ContactFormProcessor;

/**
 * What a processor reads off the request for itself: where to send the
 * visitor back once the form is saved, a field as it was sent.
 */
class FormProcessorRequestTest extends KernelTestCase
{
    public function testASavedFormGoesBackWhereTheAddressSays(): void
    {
        $processor = $this->processor(Request::create('/sign-in?redirect=/account/orders', 'POST'));

        $processor->redirectToPreviousOrToRoute('form_processor_submit', ['name' => 'contact']);

        $this->assertSame('/account/orders', $processor->getRedirectUrl());
    }

    public function testTheBodyNamesTheWayBackWhenTheAddressDoesNot(): void
    {
        $processor = $this->processor(Request::create('/sign-in', 'POST', ['redirect' => '/account/orders']));

        $processor->redirectToPreviousOrToRoute('form_processor_submit', ['name' => 'contact']);

        $this->assertSame('/account/orders', $processor->getRedirectUrl());
    }

    public function testWithoutAWayBackItGoesToTheRouteGiven(): void
    {
        // A list where a path is expected names nothing.
        $processor = $this->processor(Request::create('/sign-in?redirect[]=/account/orders', 'POST'));

        $processor->redirectToPreviousOrToRoute('form_processor_submit', ['name' => 'contact']);

        $this->assertSame('/_forms/submit/contact', $processor->getRedirectUrl());
    }

    public function testAWayBackABrowserReadsAsAnotherSiteIsNotFollowed(): void
    {
        // A browser takes a backslash for a slash, and drops tabs and line
        // breaks: each of these is `//evil.example.com` to it.
        foreach (['/\\evil.example.com', "/\t/evil.example.com", "/\n\\evil.example.com"] as $target) {
            $processor = $this->processor(Request::create('/sign-in', 'POST', ['redirect' => $target]));

            $processor->redirectToPreviousOrToRoute('form_processor_submit', ['name' => 'contact']);

            $this->assertSame('/_forms/submit/contact', $processor->getRedirectUrl(), 'Followed: ' . json_encode($target));
        }
    }

    public function testAFieldIsReadAsItWasSent(): void
    {
        $processor = $this->processor($request = Request::create('/contact', 'POST'));
        $request->request->set($processor->createForm()->getName(), ['name' => '  Ada ']);

        $this->assertSame('  Ada ', $processor->posted('name'));
        $this->assertNull($processor->posted('phone'));
    }

    private function processor(Request $request): ContactFormProcessor
    {
        self::bootKernel();
        $container = self::getContainer();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new class ($container->get('form.factory'), $requestStack, $container->get('router')) extends ContactFormProcessor {
            public function posted(string $key): mixed
            {
                return $this->getPostedRawData($key);
            }
        };
    }
}
