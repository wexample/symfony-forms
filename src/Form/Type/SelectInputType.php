<?php

namespace Wexample\SymfonyForms\Form\Type;

use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Wexample\SymfonyForms\Form\Traits\FieldOptionsTrait;
use Wexample\SymfonyForms\Helper\ChoiceViewHelper;

class SelectInputType extends \Symfony\Component\Form\AbstractType
{
    use FieldOptionsTrait;

    public function getParent(): string
    {
        return \Symfony\Component\Form\Extension\Core\Type\ChoiceType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'select_input';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('auto_translate_choices', true);
        // Where its options are read again when a field they follow changes,
        // that field's value where it says `__field:<name>__`, answering words
        // or `{ value, label }` — the versions of the pipeline chosen above.
        // The choices it is built with stay what the server accepts.
        $resolver->setDefault('options_url', null);
        $resolver->setAllowedTypes('options_url', ['null', 'string']);
        // Its choices shown in the order of their words, as the reader reads
        // them, rather than in the order given — a long list grouped by the
        // word each starts with: « Moyenne mobile : croisement » beside
        // « Moyenne mobile : écart ».
        $resolver->setDefault('sorted', false);
        $resolver->setAllowedTypes('sorted', 'bool');
        $resolver->setNormalizer('choices', function (Options $options, $choices) {
            // A list of scalars is keyed by itself, so each value is also its
            // label key. A list holding objects (entities, enums) is left to
            // ChoiceType, which reads it with `choice_value` / `choice_label`.
            if (! is_array($choices) || ! array_is_list($choices)) {
                return $choices;
            }

            foreach ($choices as $choice) {
                if (! is_scalar($choice)) {
                    return $choices;
                }
            }

            $map = [];
            foreach ($choices as $choice) {
                // A decimal is written out: as a key it would be cut to its
                // integer, and 0.25, 0.5 and 0.75 be one choice.
                $map[is_float($choice) ? (string) $choice : $choice] = $choice;
            }

            return $map;
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        parent::buildView($view, $form, $options);

        $view->vars['options_url'] = $options['options_url'];
        $view->vars['sorted'] = $options['sorted'];

        if (empty($options['auto_translate_choices'])) {
            return;
        }

        $prefix = '@form::field.'.$form->getName().'.choice.';

        $view->vars['choices'] = ChoiceViewHelper::relabelled(
            $view->vars['choices'] ?? [],
            static fn (string $value): string => $prefix.$value.'.label',
        );
    }
}
