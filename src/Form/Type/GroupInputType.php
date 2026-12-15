<?php

namespace Wexample\SymfonyForms\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Several fields held together as one value — a factor's kind, weight and
 * settings —: what a collection repeats when each of its items is more than
 * one field (`group_input.schema.json`). A form of its own, its fields added
 * as any form's; a type of the application's takes it as its parent:
 *
 * ```php
 * class FactorType extends AbstractType
 * {
 *     public function getParent(): string { return GroupInputType::class; }
 *
 *     public function buildForm(FormBuilderInterface $builder, array $options): void
 *     {
 *         $builder
 *             ->add('kind', SelectInputType::class, ['choices' => […]])
 *             ->add('every', NumberInputType::class, ['visible_when' => ['field' => 'kind', 'in' => ['schedule']]]);
 *     }
 * }
 *
 * $builder->add('factors', CollectionInputType::class, ['entry_type' => FactorType::class]);
 * ```
 *
 * Its value is a record, each field by its name; posted each under the
 * group's name — in a collection `form[factors][0][kind]`. A field of it
 * shown for some values of another (`visible_when`) follows a field of the
 * same group, of the same item: the same in the form theme, where the
 * loader's form reads the group (`data-form-group`), and in the vue drawing
 * its definition (`dynamic-field`).
 */
class GroupInputType extends AbstractType
{
    public function getParent(): string
    {
        return FormType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Named by what holds it — its collection —, never by itself.
        $resolver->setDefaults([
            'label' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'group_input';
    }
}
