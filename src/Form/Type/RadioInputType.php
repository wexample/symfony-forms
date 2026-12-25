<?php

namespace Wexample\SymfonyForms\Form\Type;

use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Wexample\SymfonyForms\Form\Traits\FieldOptionsTrait;
use Wexample\SymfonyForms\Helper\ChoiceViewHelper;

class RadioInputType extends \Symfony\Component\Form\AbstractType
{
    use FieldOptionsTrait;

    public function getParent(): string
    {
        return \Symfony\Component\Form\Extension\Core\Type\ChoiceType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'radio_input';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'expanded' => false,
            'multiple' => false,
            'auto_translate_choices' => true,
            // The options as a strip of segments, for a few short ones — a
            // window of 3 or 6 months. The same radios, the same value sent.
            'segmented' => false,
        ]);

        $resolver->setAllowedTypes('segmented', 'bool');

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

        $view->vars['segmented'] = $options['segmented'];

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
