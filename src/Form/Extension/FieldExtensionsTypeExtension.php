<?php

namespace Wexample\SymfonyForms\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Wexample\SymfonyForms\Form\FieldExtension\FieldExtensionInterface;
use Wexample\SymfonyForms\Form\FieldExtension\FieldExtensions;
use Wexample\SymfonyForms\Form\FieldExtension\ValuedFieldExtensionInterface;

/**
 * The one option every field takes for what is attached to it whatever its
 * kind (`extensions`, by name — FieldExtensionInterface): checked against
 * what each extension takes, handed to the form's building, and to the view
 * twice — `extensions` as the definition carries it, `extensions_drawn` as
 * the drawn field's components are given it, with where each stands
 * (`extension_places`).
 */
class FieldExtensionsTypeExtension extends AbstractTypeExtension
{
    public const string OPTION = 'extensions';

    /** @var array<string, FieldExtensionInterface> */
    private readonly array $extensions;

    /** @param iterable<FieldExtensionInterface> $extensions */
    public function __construct(iterable $extensions)
    {
        $byName = [];

        foreach ($extensions as $extension) {
            $byName[$extension::getName()] = $extension;
        }

        $this->extensions = $byName;
    }

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault(self::OPTION, []);
        $resolver->setAllowedTypes(self::OPTION, 'array');
        $resolver->setNormalizer(self::OPTION, function (Options $options, array $configured): array {
            $resolved = [];

            foreach ($configured as $name => $config) {
                $extension = $this->extensions[$name] ?? throw new InvalidOptionsException(sprintf(
                    'No field extension "%s": %s.',
                    $name,
                    $this->extensions ? implode(', ', array_keys($this->extensions)) : 'none is declared'
                ));
                $own = new OptionsResolver();
                $extension->configureOptions($own);
                $resolved[$name] = $own->resolve(is_array($config) ? $config : []);
            }

            return $resolved;
        });
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach ($options[self::OPTION] as $name => $config) {
            $this->extensions[$name]->buildForm($builder, $config);
        }

        // A form holding fields: before it hands each what was sent for it,
        // the field's extensions may change how it will read it; a valued
        // extension's own value, sent beside the field's, is taken out of
        // what the fields are given — no field of that name —, kept, and
        // what is wrong with it said on its field once the form is submitted.
        if ($builder->getCompound()) {
            $refused = new \WeakMap();

            $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($refused): void {
                $parent = $event->getForm();
                $data = $event->getData();
                $submitted = is_array($data) ? $data : [];
                $messages = [];

                foreach ($parent->all() as $name => $field) {
                    foreach ($field->getConfig()->getOption(self::OPTION, []) as $extension => $config) {
                        $this->extensions[$extension]->prepareSubmit($parent, $field, $submitted[$name] ?? null, $config);

                        if (! $this->extensions[$extension] instanceof ValuedFieldExtensionInterface) {
                            continue;
                        }

                        $key = FieldExtensions::key($name, $extension);

                        if (! array_key_exists($key, $submitted)) {
                            continue;
                        }

                        $value = $this->extensions[$extension]->readValue($submitted[$key], $config);
                        unset($submitted[$key]);
                        FieldExtensions::keep($parent, $name, $extension, $value);
                        $message = $this->extensions[$extension]->validateValue($value, $config);

                        if (null !== $message) {
                            $messages[$name][] = $message;
                        }
                    }
                }

                if (is_array($data)) {
                    $event->setData($submitted);
                }

                $refused[$parent] = $messages;
            });

            $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($refused): void {
                $parent = $event->getForm();

                foreach ($refused[$parent] ?? [] as $name => $messages) {
                    foreach ($messages as $message) {
                        $parent->get($name)->addError(new FormError($message));
                    }
                }

                unset($refused[$parent]);
            });
        }
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars[self::OPTION] = [];
        $view->vars[self::OPTION.'_drawn'] = [];
        // Where each drawn one stands around the control (getPlace()).
        $view->vars['extension_places'] = [];

        foreach ($options[self::OPTION] as $name => $config) {
            $this->extensions[$name]->buildView($view, $form, $config);
            $definition = $this->extensions[$name]->buildDefinition($config, $form);
            $view->vars[self::OPTION][$name] = $definition;
            // A field that is read and not written draws none: nothing of it
            // is to be acted on.
            $drawn = $form->isDisabled() ? [] : $this->extensions[$name]->buildDrawn($definition, $form);

            if ([] !== $drawn) {
                $view->vars[self::OPTION.'_drawn'][$name] = $drawn;
                $view->vars['extension_places'][$name] = $this->extensions[$name]->getPlace();
            }
        }
    }
}
