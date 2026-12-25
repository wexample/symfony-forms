<?php

namespace Wexample\SymfonyForms\EventSubscriber;

use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Wexample\SymfonyForms\Attribute\FormProcessor;
use Wexample\SymfonyForms\Service\FormProcessor\AbstractFormProcessor;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorAccessGuard;
use Wexample\SymfonyForms\Service\FormProcessor\FormResponsePayloadBuilder;
use Wexample\SymfonyHelpers\Helper\RequestHelper;
use Wexample\SymfonyHelpers\Helper\RouteHelper;

class FormProcessorRequestSubscriber implements EventSubscriberInterface
{
    public const string REQUEST_FORMS_ATTRIBUTE = '_form_processor_forms';

    public function __construct(
        private readonly ServiceLocator $processors,
        private readonly ServiceLocator $formDataResolvers,
        private readonly FormResponsePayloadBuilder $payloadBuilder,
        private readonly FormProcessorAccessGuard $accessGuard,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 5],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $reflection = RouteHelper::resolveControllerMethodReflection($request);
        if (! $reflection) {
            return;
        }

        $attributes = $reflection->getAttributes(
            FormProcessor::class,
            \ReflectionAttribute::IS_INSTANCEOF
        );

        if (empty($attributes)) {
            return;
        }

        $forms = [];

        foreach ($attributes as $attribute) {
            /** @var FormProcessor $config */
            $config = $attribute->newInstance();

            /** @var AbstractFormProcessor $processor */
            $processor = $this->processors->get($config->processorClass);
            $hasFormDataResolver = $config->formDataResolverClass !== null;
            $formData = $hasFormDataResolver
                ? $this->resolveFormData($config, $request)
                : null;

            $posted = $request->isMethod('POST');

            // Refused as the page itself would be, before anything is saved:
            // the firewall answers, a sign-in for a visitor.
            if ($posted && ! $this->accessGuard->mayReachController($reflection)) {
                throw new AccessDeniedException('Access denied for form submission.');
            }

            if ($posted && $this->accessGuard->mayProcess($processor)) {
                $form = $hasFormDataResolver
                    ? $processor->handleSubmissionWithData($request, $formData)
                    : $processor->handleSubmission($request);
                $response = $processor->handleSubmissionResponseFromForm($form);
                if ($response) {
                    $event->setResponse($response);

                    return;
                }

                // Answered by the page itself when the processor says so: the
                // controller renders it as on any other load.
                if ($form->isSubmitted() && RequestHelper::isJsonRequest($request) && ! $processor->answersWithPage()) {
                    $event->setResponse(new JsonResponse(
                        $this->payloadBuilder->build($processor, $form)
                    ));

                    return;
                }
            } else {
                $form = $hasFormDataResolver
                    ? $processor->createForm($formData)
                    : $processor->createForm();

                // A form whoever posts may not send is refused when it is the
                // one sent. On a page holding another, it is built as on any
                // other load: the roles asked are those of the form the
                // request carries.
                if ($posted && $this->isCarriedBy($form, $request)) {
                    throw new AccessDeniedException('Access denied for form submission.');
                }
            }

            $forms[$config->formArgumentName] = $form;
        }

        $request->attributes->set(self::REQUEST_FORMS_ATTRIBUTE, $forms);
    }

    /**
     * Whether the request holds a submission of this form, looked for where
     * the form itself reads it. A form without a name reads the whole body.
     */
    private function isCarriedBy(
        FormInterface $form,
        Request $request
    ): bool {
        $name = $form->getName();

        return '' === $name || $request->request->has($name) || $request->files->has($name);
    }

    private function resolveFormData(
        FormProcessor $config,
        Request $request
    ): mixed {
        return $this->formDataResolvers->get($config->formDataResolverClass)->resolve(
            $request,
            $config->formDataResolverOptions
        );
    }

    public static function getFormFromRequest(
        RequestEvent $event,
        string $argumentName
    ): ?FormInterface {
        $forms = $event->getRequest()->attributes->get(self::REQUEST_FORMS_ATTRIBUTE, []);

        return $forms[$argumentName] ?? null;
    }
}
