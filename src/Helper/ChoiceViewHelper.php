<?php

namespace Wexample\SymfonyForms\Helper;

use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;

/**
 * The views of a field's choices, worded for that field alone.
 *
 * Symfony's choice list factory caches the views it builds: two fields
 * offering the same values, with no label of their own, are handed the same
 * ChoiceView objects. Wording them in place would give every such field the
 * words of the last one built — a menu of durations saying "every day" for
 * "1 day". Each field words copies.
 */
final class ChoiceViewHelper
{
    /**
     * The choices given — views and groups of views, as a field view holds
     * them —, each a copy worded by `$label`, given its value.
     *
     * @param array<int|string, mixed>  $choices
     * @param callable(string): string $label
     *
     * @return array<int|string, mixed>
     */
    public static function relabelled(array $choices, callable $label): array
    {
        $copies = [];

        foreach ($choices as $key => $choice) {
            if ($choice instanceof ChoiceGroupView) {
                $copies[$key] = new ChoiceGroupView($choice->label, self::relabelled($choice->choices, $label));

                continue;
            }

            if ($choice instanceof ChoiceView) {
                $copy = clone $choice;
                $copy->label = $label((string) $choice->value);
                $copies[$key] = $copy;

                continue;
            }

            $copies[$key] = $choice;
        }

        return $copies;
    }
}
