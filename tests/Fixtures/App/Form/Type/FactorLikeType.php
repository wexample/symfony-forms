<?php

namespace Wexample\SymfonyForms\Tests\Fixtures\App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Wexample\SymfonyForms\Form\Type\GroupInputType;
use Wexample\SymfonyForms\Form\Type\NumberInputType;
use Wexample\SymfonyForms\Form\Type\RangeInputType;
use Wexample\SymfonyForms\Form\Type\SelectInputType;

/**
 * A group as an application writes one: a kind, a weight, and a setting
 * asked only for one of the kinds — an item of a collection.
 */
class FactorLikeType extends AbstractType
{
    public function getParent(): string
    {
        return GroupInputType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('kind', SelectInputType::class, ['label' => 'Kind', 'choices' => ['schedule', 'random'], 'auto_translate_choices' => false])
            ->add('weight', RangeInputType::class, ['label' => 'Weight', 'min' => 1, 'max' => 100])
            ->add('every', NumberInputType::class, ['label' => 'Every', 'html5' => true, 'required' => false, 'visible_when' => ['field' => 'kind', 'in' => ['schedule']]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => false]);
    }
}
