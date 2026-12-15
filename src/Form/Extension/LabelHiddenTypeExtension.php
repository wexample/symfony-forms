<?php

namespace Wexample\SymfonyForms\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A field whose label is not shown:
 *
 * ```
 * 'label_hidden' => true
 * ```
 *
 * For a field what stands over it already names — the one field under a
 * heading, an item's first under its list's. The label stays the field's
 * name for whoever reads the page aloud and for a program: drawn, and hidden
 * from sight alone (`form--group--label-hidden`). The same in the form theme
 * (its row), in `form_definition()` (`label_hidden`) and in the vue drawing
 * it (`dynamic-field`). A yes or no worded by its own label — a switch, a
 * checkbox — keeps it shown.
 */
class LabelHiddenTypeExtension extends AbstractTypeExtension
{
    public const string OPTION = 'label_hidden';

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault(self::OPTION, false);
        $resolver->setAllowedTypes(self::OPTION, 'bool');
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars[self::OPTION] = $options[self::OPTION];
    }
}
