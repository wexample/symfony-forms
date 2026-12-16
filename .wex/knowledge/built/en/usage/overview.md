`wexample/symfony-forms` is a Symfony bundle that binds the Symfony Form component to the Wexample design system: its form types (`TextInputType`, `SelectInputType`, `SwitchInputType`, `EmojiPickerType`…) carry block prefixes such as `text_input` that resolve to the design-system Twig components, and its Twig functions render those same components directly, validating the context against a JSON schema before output. Around them sits a processor layer — an `AbstractFormProcessor` paired with a form class by naming convention, the `#[FormProcessor]` attribute on a controller method, and the `_forms/submit/{name}` route — which handles submission, redirection, flash notifications and AJAX responses without repeating the `handleRequest` / `isValid` dance in every controller. It targets applications already built on `wexample/symfony-design-system` that want their forms styled, translated and processed the same way across the whole project.

## Saving an entity

A processor for a form editing a Doctrine entity extends `AbstractEntityFormProcessor`: valid, the entity the form holds — the one `#[EntityFormProcessor]` loaded, or a new one — is persisted and flushed. `beforeSave($entity, $form)` sets what the form does not; `afterSave()` defaults to staying on the page with the success notification.

```php
class ArticleFormProcessor extends AbstractEntityFormProcessor
{
    protected function beforeSave(object $entity, FormInterface $form): void
    {
        $entity->setDateUpdated(new DateTimeImmutable());
    }
}
```

## Errors on one field

`$this->addFieldError($form, 'email', 'taken')` in a processor puts the error beside the field, read from the form's domain as `field.email.error.taken`, as its label is.

## Sent here by a gate

A form a `symfony-check` gate redirected to — the `RouteRemedy` of an action stopped for missing data — points at what is missing by itself: `createForm()` reads the findings in the url, puts « Fill in the highlighted fields to continue » above the form and « This field is required to continue » beside each field a finding names by its `path`, dotted into embedded forms (`address.city`). A finding other than a missing field keeps the text of the package that raised it, a path the form does not hold goes above it. Once the form is valid, `onValid()` runs and the processor sends back to the stopped action, which checks again. Nothing to write in the processor; the texts are in `assets/common/gate.trans.yml`.

## Lengths

A text field (and every type built on it: email, tel, url, textarea, password) carries `maxlength` from the shortest `Length(max:)` among its own `constraints` and those of the property it is mapped to. An explicit `attr.maxlength` wins.

## Buttons at the foot of a modal or a panel

`'in_footer' => true` on a `SubmitInputType` leaves the button out of the form's body; `form_footer(form)` draws it, pointing at the form through its `form` attribute, wherever the page puts it — its `page_actions` block, which a modal and a panel keep at their foot:

```twig
{% block page_body %}{{ form(form) }}{% endblock %}
{% block page_actions %}{{ form_footer(form) }}{% endblock %}
```

## A form drawn by a vue

`form_definition(form)` hands a form to a vue rather than drawing it: where it is sent, under which name, its token, and each field's name, value, `required` and `maxlength`. The vue sends it as the drawn form would be — the same fields, posted to the processor's address, answered in json — and the processor validates, saves and notifies as for any other form. The design system's `inline-edit` reads that definition: a title edited in place, one field of an `$ajax` entity form.


```twig
{{ vue(render_pass, '@WexampleSymfonyDesignSystemBundle/components/form/inline-edit', {
    form: form_definition(step_title_form, { id_placeholder: '__id__' }),
    field: 'title',
}) }}
```


`id_placeholder` puts a placeholder where the entity's id stands in the address: one form serves every entity of its kind the vue shows, the vue putting the one it sends in its place.

`form_definition_for(form_class, data)` makes the form there, by its processor: for what a layout shows on every page it draws — the title of the record its header names —, no controller making it for each.

## A form in parts

`'section' => '<name>'` on a field puts it in a part of its form. The fields of a part that follow one another are drawn together under its heading — `section.<name>.label` in the form's domain —, and parts that follow one another stand side by side as the room allows, one under the other otherwise (the design system's `form--zones` of `form--section`). A field of no part stays where it is.

```php
$builder
    ->add('role', RadioInputType::class)
    ->add('left', SelectInputType::class, ['section' => 'left'])
    ->add('left_period', RangeInputType::class, ['section' => 'left', 'visible_when' => ['field' => 'left', 'in' => ['ema', 'sma']]])
    ->add('right', SelectInputType::class, ['section' => 'right']);
```

Every way the form is drawn lays it the same (FormSectionHelper): the form theme's rows, `form_definition()` — its `sections`, each field's `section` — and the design system's `dynamic-form`. A part whose fields are all hidden by `visible_when` is hidden with them, by the loader's form and by `dynamic-form` alike.

## A label not shown

`'label_hidden' => true` on a field draws its label and hides it from sight: for a field what stands over it already names — the one field under a heading, the first of an item under its list's label. The label stays the field's name for whoever reads the page aloud and for a program — `'label' => false` would leave the field unnamed. The same in the form theme (its row, `form--group--label-hidden`), in `form_definition()` (`label_hidden`) and in `dynamic-field`. A switch or a checkbox, worded by its own label, keeps it shown.

## A number on a knob

`KnobInputType` turns a number on a knob, as a studio's console holds its settings: a range's number (`min`, `max`, `step`, `suffix`), small among others, for a page whose readers know what each setting does. Its label is a word under it, the value said in its place while it is turned or pointed at; what it is for (`help`) is its tooltip's, never a line under it. `origin` is where its arc starts and where it rests holding nothing — its least when unset, the middle of the scale for a balance:

```php
$builder->add('pan', KnobInputType::class, ['label' => 'Pan', 'help' => 'Left or right.', 'min' => -100, 'max' => 100, 'origin' => 0]);
```

Drawn by the design system's `knob-input` in the theme and in `dynamic-form` alike; `form_definition()` hands it as kind `knob`. `mini` draws it half its size, its ring alone, its label and help in its tooltip — for a dense row of settings. Its value is typed in once its caption is double-clicked, in every flavour.

## A collection of groups

An item of a collection that is more than one field — a factor's kind, weight and settings — is a group: a type of the application's whose parent is `GroupInputType`, its fields added as any form's, given to the collection as its `entry_type`.

```php
class FactorType extends AbstractType
{
    public function getParent(): string
    {
        return GroupInputType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('kind', SelectInputType::class, ['choices' => ['schedule', 'random']])
            ->add('weight', RangeInputType::class, ['min' => 1, 'max' => 100])
            ->add('every', NumberInputType::class, ['visible_when' => ['field' => 'kind', 'in' => ['schedule']]]);
    }
}

$builder->add('factors', CollectionInputType::class, [
    'entry_type' => FactorType::class,
    'prototype_data' => ['kind' => 'schedule', 'weight' => 50],
    'delete_empty' => false,
]);
```

The collection's value is a list of records, each field by its name; posted `form[factors][0][kind]`. As many items as wanted, added, taken off and moved as any collection's. `prototype_data` is what an item added starts from, in the drawn form and in `form_definition()` alike (its `template`).

A field of a group shown for some values of another (`visible_when`) follows a field of the same group — of the same item. Every way the form is drawn reads it so: the form theme marks each group (`data-form-group`), which the loader's form reads a row's condition in; `form_definition()` hands the group as the collection's `entry` (`type: group`, its `fields`), which the design system's `dynamic-field` draws an item each. An error on a field of an item is said under that field: add it on `$form->get('factors')->get($index)->get('every')`.

A group holds single fields: no group, no collection in one.

## Pairs of words

`KeyValueInputType` edits a record — metadata, headers, parameters —: `['lang' => 'fr']` on the model, a list of pairs in the order written on the field, posted each under its index (`form[field][0][key]`, `form[field][0][value]`). The twig field and the vue one (through `form_definition()`, kind `key_value`, its `pairs`) are the design system's `key-value-input`. Read back, a blank line is dropped and nothing written is `null`; a value without its key or a key written twice is refused with the field's `invalid_message`, never dropped. Values are text: a number or a boolean of the record is read as its text and given back so.

## Words kept as tags

`TagsInputType` holds a list of words, posted as one text the `separator` joins. Its other options say what the field offers and how it draws its tags, the same in the twig field and the vue one (the design system's `tags-input`), and handed on by `form_definition()` (kind `tags`, its `tags`): `suggestions` (words, `value => label`, or `['value' => …, 'label' => …]`), `suggestions_url` (asked with `?q=` as the words are typed, answering words or `{ value, label }`), `tone` and `glyph` (the marker every tag wears: a state's tone or a category's, `cat-straw`).

## One choice, searched

`SelectInputType` takes `sorted` (`false` by default): its choices shown in the order of their words once worded — the reader's language ordering them, `É` beside `E` —, in the form definition handed to a vue as in the form theme; a long list grouped by the word each label starts with (« Moyenne mobile : croisement », « Moyenne mobile : écart ») stays readable.

`SearchSelectInputType` is a choice among options too many to send — a registry —: a text, posted as it is, drawn by the design system's `search-select-input`. `options` (words, `value => label`, or `['value' => …, 'label' => …]`) are those it holds itself, `options_url` a source asked as the words are typed (`?q=`, answering words or `{ value, label }`), `value_label` the label of the value given where its options do not hold it — else the field asks the source. It is not a choice type: holding only some options, it does not check the value is one of them; the application does, by a constraint on the field. `form_definition()` hands it as kind `search_select`.

## A colour

`ColorInputType` holds a colour as `#rrggbb`, lowercase: `#abc` and `ABC` read as `#aabbcc`, nothing typed is `null`, what is not a colour refused with the field's `invalid_message`. `swatches` are the colours offered (`#hex`, `#hex => label`, or `['value' => …, 'label' => …]`). Drawn by the design system's `color-input`; `form_definition()` hands it as kind `color`.

## A field standardised

A field of an application — the stamps of a message, the labels of a ticket — is a type of the design system with its options preset, not a field of its own: a `FormType` whose `getParent()` is the generic type and whose `configureOptions()` sets its defaults, nothing drawn and nothing read of its own. A form naming another option still wins over the default.

```php
class StampsInputType extends AbstractType
{
    public function getParent(): string
    {
        return TagsInputType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'tone' => 'cat-straw',
            'glyph' => 'ph:bold/tag',
            'suggestions_url' => $this->urlGenerator->generate('api_stamp_list'),
        ]);
    }
}
```

Its twig field is the generic one's (the theme's block for the parent's prefix), its kind in `form_definition()` the generic one's, so `dynamic-form` draws it with no more. Its vue face, where a vue draws it alone, extends the generic component with the same defaults — see the design system's « A field standardised ». The demo's `DemoStampsInputType` and `demo-stamps-input` are one.

## A field standardised, drawn its own way

A type of the application's standardising a field (« A field standardised ») may name itself: `'variant' => 'weight'` among its defaults. `form_definition()` hands the name on beside the field's kind (`variant`), and a vue handed a component under that name draws the field with it — `dynamic-form`'s `fieldComponents`, `{ weight: { component, props } }` —, any other the field of its kind. In a form drawn by the server, the type's own block does the same (`getBlockPrefix()`). What the field holds and how it is sent stay its kind's: the name changes how it is drawn and what it does on the page, nothing else.

## Choosing an entity

`EntitySelectInputType` offers every row of a short table at once, as a select — a team among ten —, with Doctrine's EntityType options (`class`, `choice_label`, `query_builder`); the labels are the data, not translated. A long table is searched rather than listed: symfony-search's `EntitySearchInputType`.

## Checkbox or switch

`CheckboxInputType` and `SwitchInputType` hold the same boolean, drawn as a box or as a switch; the application picks. `TelInputType` is the text input typed `tel`, for a phone's keypad.

## A form open to anyone

`ProofOfWorkInputType` is the captcha of a form anyone may send — a contact form, a sign-up. Nothing is shown and nothing is asked:

```php
$builder->add('captcha', ProofOfWorkInputType::class);
```

The field draws a challenge from symfony-security's `ProofOfWorkService` each time it is rendered; the design system's `form/proof-of-work-input` component solves it in the browser while the form is filled in, and holds the submission back for the moment it takes when the form is sent sooner. Beside it, a text field hidden from people and from screen readers (`website`) is offered to programs, which fill in whatever they find. On submission a missing, wrong, spent or too quick solution, or a filled trap, puts « The form could not be verified as sent by a person » above the form (`assets/common/proof_of_work.trans.yml`).

The field is not mapped. A solution sends one submission: a form whose processor `answersWithPage()` draws a new challenge with the page answering a refused submission. A form answered in JSON keeps the spent one; reload it to send again.
