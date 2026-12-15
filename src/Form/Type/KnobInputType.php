<?php

namespace Wexample\SymfonyForms\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A number turned on a knob, as a studio's console holds its settings —
 * drawn by the design system's knob input: a range's number (`min`, `max`,
 * `step`, `suffix`), small among others, its label a word under it, what it
 * is for (`help`) its tooltip's rather than a line under it. For a page whose
 * readers know what each setting does.
 *
 * `origin`: where its arc starts and where it rests holding nothing — its
 * least when unset, the middle of the scale for a balance (`0` from -100 to
 * 100). `mini`: half its size, its ring alone, its label and what it is
 * for its tooltip's — for a dense row of settings. Its value typed in once
 * its caption is double-clicked. Handed on by `form_definition()` as kind
 * `knob`.
 */
class KnobInputType extends AbstractType
{
    public function getParent(): string
    {
        return RangeInputType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('origin', null);
        $resolver->setAllowedTypes('origin', ['null', 'int', 'float']);
        $resolver->setDefault('mini', false);
        $resolver->setAllowedTypes('mini', 'bool');
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['origin'] = $options['origin'];
        $view->vars['mini'] = $options['mini'];
    }

    public function getBlockPrefix(): string
    {
        return 'knob_input';
    }
}
