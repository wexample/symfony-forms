<?php

namespace Wexample\SymfonyForms\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The name an application gives a field it standardised — a type of the
 * design system with its options preset (« A field standardised ») —, said by
 * the type itself:
 *
 * ```php
 * class WeightInputType extends AbstractType
 * {
 *     public function getParent(): string { return RangeInputType::class; }
 *
 *     public function configureOptions(OptionsResolver $resolver): void
 *     {
 *         $resolver->setDefaults(['variant' => 'weight']);
 *     }
 * }
 * ```
 *
 * `form_definition()` hands it on beside the field's kind (`variant`): a vue
 * handed a component of that name draws the field with it (`dynamic-form`'s
 * `fieldComponents`), any other draws the field of its kind. In a form drawn
 * by the server, the type's own block does the same (`getBlockPrefix()`, a
 * block of the application's theme). What the field holds and how it is sent
 * stay its kind's.
 */
class VariantTypeExtension extends AbstractTypeExtension
{
    public const string OPTION = 'variant';

    private const string PATTERN = '/^[a-z][a-z0-9_]*$/';

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault(self::OPTION, null);
        $resolver->setAllowedTypes(self::OPTION, ['null', 'string']);
        $resolver->setNormalizer(self::OPTION, static function (Options $options, ?string $variant): ?string {
            if (null !== $variant && 1 !== preg_match(self::PATTERN, $variant)) {
                throw new InvalidOptionsException('"variant" takes a name in lowercase letters, digits and underscores, or null.');
            }

            return $variant;
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars[self::OPTION] = $options[self::OPTION];
    }
}
