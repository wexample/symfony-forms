<?php

namespace Wexample\SymfonyForms\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Wexample\SymfonyForms\Helper\FormSectionHelper;

/**
 * A field standing in a part of its form, by the part's name:
 *
 * ```
 * 'section' => 'left'
 * ```
 *
 * The fields of a part that follow one another are drawn together under its
 * heading — `section.<name>.label` in the form's domain —, parts that follow
 * one another side by side as the room allows (FormSectionHelper). The same
 * in the form theme (its rows, `section_layout`), in `form_definition()`
 * (`sections`, each field's `section`) and in the vue drawing it
 * (`dynamic-form`); a part whose fields are all hidden (`visible_when`) is
 * hidden with them in each.
 *
 * `'sections_framed' => true` on the form sets each part on a ground and an
 * edge of its own — a form standing on the page or in a zone, not in a card
 * already framing it (`form--zones--framed`, `sections_framed`).
 */
class SectionTypeExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault(FormSectionHelper::OPTION, null);
        $resolver->setDefault(FormSectionHelper::OPTION_FRAMED, false);
        $resolver->setAllowedTypes(FormSectionHelper::OPTION_FRAMED, 'bool');
        $resolver->setAllowedTypes(FormSectionHelper::OPTION, ['null', 'string']);
        $resolver->setNormalizer(FormSectionHelper::OPTION, static function (Options $options, ?string $section): ?string {
            if ('' === $section) {
                throw new InvalidOptionsException('"section" takes the name of a part of the form, or null.');
            }

            return $section;
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars[FormSectionHelper::OPTION] = $options[FormSectionHelper::OPTION];
        $view->vars[FormSectionHelper::OPTION_FRAMED] = $options[FormSectionHelper::OPTION_FRAMED];
    }

    /** A form whose children stand in parts: how its rows are laid, for its theme. */
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        if ([] !== FormSectionHelper::sectionNames($view)) {
            $view->vars['section_layout'] = FormSectionHelper::layout($view);
        }
    }
}
