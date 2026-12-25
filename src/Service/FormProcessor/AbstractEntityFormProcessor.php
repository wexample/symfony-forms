<?php

namespace Wexample\SymfonyForms\Service\FormProcessor;

use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;
use Wexample\SymfonyForms\Controller\FormController;

/**
 * The processor of a form editing a Doctrine entity — the one
 * `#[EntityFormProcessor]` hands it, or a new one —: valid, the entity is
 * saved. `beforeSave()` for what the form does not set, `afterSave()` for what
 * follows; by default the page carries on and says it is saved.
 *
 * Sent in the background (`ajax`), the form posts to the entity's own submit
 * address, its id in it, and the entity is found again there by the form's
 * `data_class`: the page that drew the form is not the one receiving it.
 *
 * Whose entity it is, the processor says in `assertMayEdit()`: asked on every
 * road a submission takes, before the form reads anything of it.
 */
abstract class AbstractEntityFormProcessor extends AbstractFormProcessor
{
    private const string ROUTE_PARAM_ID = 'id';

    protected EntityManagerInterface $entityManager;

    #[Required]
    public function setEntityManager(EntityManagerInterface $entityManager): void
    {
        $this->entityManager = $entityManager;
    }

    public function getFormActionRoute(): string
    {
        return FormController::ROUTE_NAME_PREFIX.FormController::ROUTE_ENTITY_FORM_PROCESSOR_SUBMIT;
    }

    public function getFormActionArgs($data): array
    {
        $id = is_object($data) && method_exists($data, 'getId') ? $data->getId() : null;

        return parent::getFormActionArgs($data) + ($id !== null ? [self::ROUTE_PARAM_ID => (string) $id] : []);
    }

    /**
     * The submit address of the entity whose id is `$id` — or a placeholder
     * standing for it, for a form serving every entity of its kind
     * (`form_definition_for(form, null, { id_placeholder })`).
     */
    public function createFormActionForId(string $id): string
    {
        return $this->urlGenerator->generate(
            $this->getFormActionRoute(),
            parent::getFormActionArgs(null) + [self::ROUTE_PARAM_ID => $id]
        );
    }

    /**
     * The entity whose id is `$id`, submitted in code (`submitValues()`).
     *
     * @param array<string, mixed> $values
     *
     * @throws NotFoundHttpException when there is no such entity
     */
    public function submitValuesFor(string $id, array $values): FormInterface
    {
        return $this->submitValues($this->findEntity($id), $values);
    }

    public function submitValues(mixed $data, array $values): FormInterface
    {
        if (is_object($data)) {
            $this->assertMayEdit($data);
        }

        return parent::submitValues($data, $values);
    }

    public function handleSubmission(Request $request): FormInterface
    {
        $id = $request->attributes->get(self::ROUTE_PARAM_ID);

        // No id: the creation form, which edits a new entity.
        if ($id === null) {
            return parent::handleSubmission($request);
        }

        return $this->handleSubmissionWithData($request, $this->findEntity((string) $id));
    }

    public function handleSubmissionWithData(
        Request $request,
        $data = null
    ): FormInterface {
        // The entity's own address and the page's post both end here.
        if (is_object($data)) {
            $this->assertMayEdit($data);
        }

        return parent::handleSubmissionWithData($request, $data);
    }

    /**
     * Whether whoever asks may edit this entity — the one found by its id, or
     * the one the page handed. Called before the form reads anything of the
     * submission, whatever brought it: the entity's submit address, the post
     * of the page that drew the form, a call made in code. To refuse, throw —
     * a NotFoundHttpException where the entity is not to be known of.
     *
     * Nothing by default: a form any holder of the processor's roles may post
     * for any entity of its kind. A processor whose entities belong to someone
     * checks it here, and nowhere a road could miss.
     */
    protected function assertMayEdit(object $entity): void
    {
    }

    /**
     * The entity the form edits, by its id, found by the form's `data_class`.
     *
     * @throws NotFoundHttpException when there is no such entity
     */
    private function findEntity(string $id): object
    {
        $entityClass = $this->formFactory->createBuilder(static::getFormClass())->getDataClass();

        try {
            $entity = $entityClass ? $this->entityManager->getRepository($entityClass)->find($id) : null;
        } catch (ConversionException) {
            // An id of another shape than the entity's — a word where a uuid is: no such entity.
            $entity = null;
        }

        if (! $entity) {
            throw new NotFoundHttpException(($entityClass ?? static::getFormClass()).' not found: '.$id);
        }

        return $entity;
    }

    protected function processSubmittedForm(FormInterface $form): void
    {
        try {
            parent::processSubmittedForm($form);
        } catch (Throwable $exception) {
            $this->forgetSubmittedValues($form);

            throw $exception;
        }

        if ($form->isSubmitted() && ! $form->isValid()) {
            $this->forgetSubmittedValues($form);
        }
    }

    /**
     * A refused submission has already written its values on the entity the
     * form is bound to. Left there, the next flush of the request — a line of
     * history, a visit counted, the answer an agent's call is kept with —
     * would save them with it: the entity is read again as the database has
     * it. One never saved is not known of the entity manager, and has nothing
     * to go back to.
     */
    private function forgetSubmittedValues(FormInterface $form): void
    {
        $entity = $form->getData();

        if (is_object($entity) && $this->entityManager->isOpen() && $this->entityManager->contains($entity)) {
            $this->entityManager->refresh($entity);
        }
    }

    public function onValid(FormInterface $form): void
    {
        $entity = $form->getData();

        $this->beforeSave($entity, $form);
        $this->entityManager->persist($entity);
        $this->entityManager->flush();
        $this->afterSave($entity, $form);
    }

    protected function beforeSave(object $entity, FormInterface $form): void
    {
    }

    protected function afterSave(object $entity, FormInterface $form): void
    {
        $this->setSuccessAction(['type' => self::ACTION_DEFAULT]);
        $this->setNotification('@form::success.message');
    }
}
