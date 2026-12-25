<?php

namespace Wexample\SymfonyForms\Service\FormProcessor;

use RuntimeException;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Wexample\Helpers\Helper\ClassHelper;
use Wexample\SymfonyCheck\Helper\GateHelper;
use Wexample\SymfonyForms\Form\AbstractForm;
use Wexample\SymfonyForms\Helper\FormGateHelper;
use Wexample\SymfonyHelpers\Helper\RequestHelper;
use Wexample\SymfonyTranslations\Translation\Translator;
use Symfony\Contracts\Service\ResetInterface;

abstract class AbstractFormProcessor implements ResetInterface
{
    public const string CLASS_EXTENSION = 'Processor';
    public const string FORM_SUBMIT_ROUTE = 'form_processor_submit';
    public const string VAR_FORM_DATA = 'formData';
    private const string FORM_NAMESPACE_SEGMENT = '\\Form\\';
    private const string PROCESSOR_NAMESPACE_SEGMENT = '\\Service\\FormProcessor\\';
    private const string REQUEST_REDIRECT_PARAM = 'redirect';
    private const string SESSION_REDIRECT_TARGET = 'app.redirect_target';
    private const string SESSION_SECURITY_TARGET = '_security.main.target_path';
    public const string ACTION_REDIRECT = 'redirect';
    public const string ACTION_RELOAD = 'reload';
    public const string ACTION_DEFAULT = 'default';
    public const string ACTION_EMBED_STAY = 'embed_stay';
    public const string ACTION_EMBED_REDIRECT = 'embed_redirect';

    // Read at each use and not kept from the construction: a service lives as
    // long as the worker serving it, the request it was built for does not.
    protected ?Request $request {
        get => $this->requestStack->getCurrentRequest();
    }

    protected ?array $successAction = null;
    protected ?Notification $notification = null;

    public function __construct(
        protected FormFactoryInterface $formFactory,
        private readonly RequestStack $requestStack,
        protected UrlGeneratorInterface $urlGenerator
    ) {
    }

    /**
     * What a submission produced — its notification, where to go next — is
     * answered once: kept, the next visitor's submission would inherit it.
     */
    public function reset(): void
    {
        $this->successAction = null;
        $this->notification = null;
    }

    public function createForm(
        $data = null,
        array $options = []
    ): FormInterface {
        $formClass = static::getFormClass();

        if (! class_exists($formClass)) {
            throw new RuntimeException(
                sprintf(
                    'Unable to find form %s related to processor %s.',
                    $formClass,
                    static::class
                )
            );
        }

        if (! isset($options['action'])) {
            $action = $this->createFormAction($data);
            if ($action) {
                $options['action'] = $action;
            }
        }

        $form = $this->formFactory->create(
            $formClass,
            $data,
            $options
        );

        // Sent here by a gate: point at what it is waiting for, until the
        // submission validates the form again.
        if ($this->request?->isMethodSafe()) {
            FormGateHelper::addFindingErrors($form, GateHelper::getFindings($this->request));
        }

        return $form;
    }

    /**
     * Return the form class name matching with this processor.
     * By default, search the form which have the same name as the current
     * processor.
     */
    public static function getFormClass(): string
    {
        $formClass = static::guessFormClass();

        if (! $formClass || ! class_exists($formClass)) {
            throw new RuntimeException(sprintf(
                'Unable to resolve form class for %s. Override getFormClass().',
                static::class
            ));
        }

        return $formClass;
    }

    public function createFormAction($data): ?string
    {
        $formClass = static::getFormClass();
        $ajaxEnabled = property_exists($formClass, 'ajax') && $formClass::$ajax;

        if ($ajaxEnabled) {
            return $this->urlGenerator->generate(
                $this->getFormActionRoute(),
                $this->getFormActionArgs($data) + $this->getGateQuery()
            );
        }

        if ($this->request) {
            return $this->request->getRequestUri();
        }

        return null;
    }

    /**
     * What a gate passed in the url, carried to the submit route so the
     * saved form still knows where to go back.
     */
    private function getGateQuery(): array
    {
        if (! $this->request || [] === GateHelper::getFindings($this->request)) {
            return [];
        }

        return array_filter([
            GateHelper::QUERY_FINDINGS => $this->request->query->all(GateHelper::QUERY_FINDINGS),
            GateHelper::QUERY_DESTINATION => $this->request->query->get(GateHelper::QUERY_DESTINATION),
        ]);
    }

    public function getFormActionRoute(): string
    {
        return self::FORM_SUBMIT_ROUTE;
    }

    public function getFormActionArgs($data): array
    {
        return [
            'name' => ClassHelper::longTableized(static::getFormClass()),
        ];
    }

    public function formIsSubmitted(FormInterface $form): bool
    {
        return $form->isSubmitted();
    }

    public function handleSubmission(
        Request $request
    ): FormInterface {
        $form = $this->createFormSubmitted($request);

        $form->handleRequest($request);

        $this->processSubmittedForm($form);

        return $form;
    }

    public function handleSubmissionWithData(
        Request $request,
        $data = null
    ): FormInterface {
        $form = $this->createForm($data);

        $form->handleRequest($request);

        $this->processSubmittedForm($form);

        return $form;
    }

    /**
     * A submission made in code — an agent's call, run on the server as the
     * user —: the values handed to the form as a post would hand them, then
     * processed as one, its checks, its validation and its saving the same.
     * Only the fields given change. No token: no page sent it, there is no
     * other site's page to tell it from.
     *
     * @param array<string, mixed> $values
     */
    public function submitValues(mixed $data, array $values): FormInterface
    {
        // The token is an option of the form only where the application
        // protects its forms with one: named elsewhere, it would be refused.
        $tokenIsAnOption = $this->formFactory
            ->createBuilder(static::getFormClass())
            ->getType()
            ->getOptionsResolver()
            ->isDefined('csrf_protection');

        $form = $this->createForm($data, $tokenIsAnOption ? ['csrf_protection' => false] : []);
        $form->submit($values, false);

        $this->processSubmittedForm($form);

        return $form;
    }

    public function handleSubmissionResponse(Request $request, $data = null): ?Response
    {
        if (! $request->isMethod(Request::METHOD_POST)) {
            return null;
        }

        $form = $data !== null
            ? $this->handleSubmissionWithData($request, $data)
            : $this->handleSubmission($request);

        return $this->handleSubmissionResponseFromForm($form);
    }

    /**
     * Only handles the responses a processor can decide on its own. Building
     * the JSON payload belongs to the transport layer, which knows whether the
     * caller expects one.
     */
    public function handleSubmissionResponseFromForm(FormInterface $form): ?Response
    {
        if (! $form->isSubmitted() || ! $form->isValid()) {
            return null;
        }

        $url = $this->getRedirectUrl();

        // A page load discards anything carried by the response payload,
        // so the notification travels through the session instead.
        if ($url || ! $this->expectsJsonResponse()) {
            $this->dispatchNotificationFlash();
        }

        return $url && ! $this->expectsJsonResponse()
            ? new RedirectResponse($url)
            : null;
    }

    private function expectsJsonResponse(): bool
    {
        return $this->request && RequestHelper::isJsonRequest($this->request);
    }

    protected function processSubmittedForm(FormInterface $form): void
    {
        if ($this->formIsSubmitted($form)) {
            $this->onSubmitted($form);

            $isValid = $this->formIsValid($form);

            if ($isValid) {
                $this->onValid($form);
                $this->redirectToGateDestination();
            } else {
                $this->onInvalid($form);
            }

            $this->resolveNotificationDomain($form);
        }
    }
    /**
     * Back to the action a gate stopped, once its form is saved: the action
     * checks again, and sends to the next form if something is still missing.
     */
    private function redirectToGateDestination(): void
    {
        if ($this->request
            && [] !== GateHelper::getFindings($this->request)
            && $destination = GateHelper::getDestination($this->request)
        ) {
            $this->redirect($destination);
        }
    }

    public function createFormSubmitted(
        Request $request
    ): FormInterface {
        return $this->createForm(
            $this->handleSubmittedRequest($request)
        );
    }

    public function handleSubmittedRequest(Request $request)
    {
        return null;
    }

    public function onSubmitted(
        FormInterface $form
    ) {
        // To override by children.
    }

    public function formIsValid(FormInterface $form): bool
    {
        return $form->isValid();
    }

    public function onValid(
        FormInterface $form
    ) {
        // To override by children.
    }
    public function onInvalid(
        FormInterface $form
    ) {
        // To override by children.
    }

    public function setSuccessAction(array $action): void
    {
        $this->successAction = $action;
    }

    public function getSuccessAction(): ?array
    {
        return $this->successAction;
    }

    public function setNotification(
        string $message,
        string $type = Notification::TYPE_SUCCESS,
        ?array $action = null
    ): Notification {
        return $this->notification = new Notification($message, $type, $action);
    }

    public function getNotification(): ?Notification
    {
        return $this->notification;
    }

    /**
     * Turns a `@form::` prefixed message into an absolute translation key, so
     * it stays translatable outside of the form translation domain context.
     */
    private function resolveNotificationDomain(FormInterface $form): void
    {
        if (! $this->notification) {
            return;
        }

        $alias = Translator::DOMAIN_PREFIX
            . Translator::DOMAIN_TYPE_FORM
            . Translator::DOMAIN_SEPARATOR;

        $resolve = static fn (string $key): string => str_starts_with($key, $alias)
            ? AbstractForm::transFormDomain($form) . Translator::DOMAIN_SEPARATOR . substr($key, strlen($alias))
            : $key;

        $this->notification->setMessage($resolve($this->notification->getMessage()));

        // The label of its action is a key of the same form.
        $action = $this->notification->getAction();
        if ($action) {
            $this->notification->setAction(['label' => $resolve($action['label'])] + $action);
        }
    }

    private function dispatchNotificationFlash(): void
    {
        if (! $this->notification || ! $this->request?->hasSession()) {
            return;
        }

        $session = $this->request->getSession();

        if (! $session instanceof FlashBagAwareSessionInterface) {
            return;
        }

        $session->getFlashBag()->add(
            $this->notification->getType(),
            $this->notification->toArray()
        );

        // Consumed: it must not be carried by a payload built afterwards.
        $this->notification = null;
    }

    protected function addFormErrorFromApiKey(
        FormInterface $form,
        string $errorKey,
        string $prefix = 'error.'
    ): void {
        $key = $prefix . $errorKey . '.message';
        $translationKey = '@form::' . $key;
        $form->addError(new \Symfony\Component\Form\FormError($translationKey));
    }

    /**
     * An error on one field, shown beside it rather than above the form:
     * `field.<name>.error.<code>` in the form's domain, as its label is.
     */
    protected function addFieldError(
        FormInterface $form,
        string $field,
        string $code,
        array $parameters = []
    ): void {
        $form->get($field)->addError(
            new \Symfony\Component\Form\FormError('@form::field.' . $field . '.error.' . $code, null, $parameters)
        );
    }

    public function getSuccessRedirectUrl(FormInterface $form): ?string
    {
        return null;
    }
    public function getRedirectUrl(): ?string
    {
        $action = $this->getSuccessAction();
        if (is_array($action)
            && ($action['type'] ?? null) === self::ACTION_REDIRECT
            && ! empty($action['url'])
        ) {
            return (string) $action['url'];
        }

        return null;
    }

    /**
     * Whether a submission sent by a script — from a modal, an embed — is
     * answered by the page itself, rendered as on any other load, rather than
     * by the json payload: for what only the page answering this very
     * submission can show, a secret issued once. Without a redirect, the page
     * holding the form takes it where the page asks to keep its navigation
     * (`data-page-navigation="contained"`).
     */
    public function answersWithPage(): bool
    {
        return false;
    }

    public function getRequiredRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function redirectToRoute(
        string $routeName,
        array $params = []
    ): void {
        $this->redirect(
            $this->urlGenerator->generate($routeName, $params)
        );
    }

    public function redirectToPreviousOrToRoute(
        string $routeName,
        array $parameters = []
    ): void {
        $target = null;

        if ($this->request) {
            $candidate = $this->getRequestValue(self::REQUEST_REDIRECT_PARAM);
            $target = is_string($candidate) ? $candidate : null;
        }

        $session = $this->request?->getSession();

        if (! $target && $session) {
            $candidate = $session->get(self::SESSION_REDIRECT_TARGET)
                ?? $session->get(self::SESSION_SECURITY_TARGET);
            $target = is_string($candidate) ? $candidate : null;
        }

        if ($session) {
            $session->remove(self::SESSION_REDIRECT_TARGET);
            $session->remove(self::SESSION_SECURITY_TARGET);
        }

        if ($target && $this->isSafeRedirectTarget($target)) {
            $this->redirect($target);

            return;
        }

        $this->redirect($this->urlGenerator->generate($routeName, $parameters));
    }

    public function redirect(string $url): void
    {
        $this->setSuccessAction([
            'type' => self::ACTION_REDIRECT,
            'url' => $url,
        ]);
    }

    /**
     * A path of this site, holding nothing a browser turns into the start of
     * another site's address: it takes a backslash for a slash, and drops
     * tabs and line breaks, so `/\host` is `//host` to it.
     */
    private function isSafeRedirectTarget(string $target): bool
    {
        return str_starts_with($target, '/')
            && ! str_starts_with($target, '//')
            && ! preg_match('/[\\\\\x00-\x20]/', $target);
    }

    protected function getPostedRawData(string $key)
    {
        if (! $this->request) {
            return null;
        }

        $data = $this->getRequestValue(
            ClassHelper::getTableizedName(static::getFormClass())
        );

        return is_array($data) ? $data[$key] ?? null : null;
    }

    /**
     * A value of the request by its name, from the address then from the
     * body, whatever its shape. `Request::get()` read them so, and Symfony 8
     * no longer has it.
     */
    private function getRequestValue(string $name): mixed
    {
        return $this->request?->query->all()[$name]
            ?? $this->request?->request->all()[$name]
            ?? null;
    }
    /**
     * The form paired with this processor by name alone.
     *
     * Only the `Service\FormProcessor` segment and the `Processor` suffix are
     * read, so whatever stands before them is kept: `App` in an application,
     * a bundle's own prefix in a bundle. Both then resolve without an override.
     */
    protected static function guessFormClass(): ?string
    {
        $processorClass = static::class;
        $suffix = static::CLASS_EXTENSION;

        if (! str_ends_with($processorClass, $suffix)) {
            return null;
        }

        $position = strrpos($processorClass, self::PROCESSOR_NAMESPACE_SEGMENT);

        if ($position === false) {
            return null;
        }

        return substr($processorClass, 0, $position)
            . self::FORM_NAMESPACE_SEGMENT
            . substr(
                $processorClass,
                $position + strlen(self::PROCESSOR_NAMESPACE_SEGMENT),
                -strlen($suffix)
            );
    }
}
