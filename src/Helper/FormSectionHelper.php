<?php

namespace Wexample\SymfonyForms\Helper;

use Symfony\Component\Form\FormView;

/**
 * How a form in parts is laid (`section`, SectionTypeExtension), the same
 * for every way it is drawn — the form theme, `form_definition()` and the
 * vue drawing it: the fields of a part that follow one another together
 * under its heading, parts that follow one another side by side as the room
 * allows (the design system's `form--zones` of `form--section`), a field
 * of no part where it stands.
 */
final class FormSectionHelper
{
    public const string OPTION = 'section';

    /** A form's parts each on a ground and an edge of their own (`form--zones--framed`). */
    public const string OPTION_FRAMED = 'sections_framed';

    /**
     * Its parts in the order they come, each once: `[name, …]`. None, a form
     * not in parts.
     *
     * @return list<string>
     */
    public static function sectionNames(FormView $form): array
    {
        $names = [];

        foreach ($form->children as $child) {
            $section = $child->vars[self::OPTION] ?? null;

            if (null !== $section && ! in_array($section, $names, true)) {
                $names[] = $section;
            }
        }

        return $names;
    }

    /**
     * Its children as they are laid: `['field' => name]` for one of no part,
     * `['zones' => [['name' => part, 'fields' => [name, …]], …]]` for parts
     * following one another.
     *
     * @return list<array{field: string}|array{zones: list<array{name: string, fields: list<string>}>}>
     */
    public static function layout(FormView $form): array
    {
        $layout = [];

        foreach ($form->children as $name => $child) {
            $section = $child->vars[self::OPTION] ?? null;
            $last = array_key_last($layout);

            if (null === $section) {
                $layout[] = ['field' => (string) $name];

                continue;
            }

            if (null === $last || ! isset($layout[$last]['zones'])) {
                $layout[] = ['zones' => []];
                $last = array_key_last($layout);
            }

            $zone = array_key_last($layout[$last]['zones']);

            if (null !== $zone && $layout[$last]['zones'][$zone]['name'] === $section) {
                $layout[$last]['zones'][$zone]['fields'][] = (string) $name;
            } else {
                $layout[$last]['zones'][] = ['name' => $section, 'fields' => [(string) $name]];
            }
        }

        return $layout;
    }

    /** The translation key of a part's heading, in the form's domain, as a field's label is `field.<name>.label`. */
    public static function labelKey(string $section): string
    {
        return 'section.'.$section.'.label';
    }
}
