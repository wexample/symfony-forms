<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Wexample\SymfonyForms\Form\Type\CollectionInputType;
use Wexample\SymfonyForms\Form\Type\NumberInputType;
use Wexample\SymfonyForms\Form\Type\TextareaInputType;
use Wexample\SymfonyForms\Helper\FormHelper;
use Wexample\SymfonyForms\Service\FormDefinitionBuilder;
use Wexample\SymfonyForms\Service\FormRenderingService;
use Wexample\SymfonyForms\Service\FormSchemaLoader;
use Wexample\SymfonyForms\Tests\Fixtures\App\Form\Type\FactorLikeType;
use Wexample\SymfonyForms\Tests\Traits\RendersFormsTrait;

/**
 * Several values of one kind: drawn an item each with what adds one, handed
 * to a vue as its entry and its items, read back in the order posted, an
 * item left empty dropped. An item of several fields — a group — the same:
 * drawn, handed and read back a record each.
 */
class CollectionInputTest extends KernelTestCase
{
    use RendersFormsTrait;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testItemsAreDrawnUnderTheirIndexWithThePrototypeOfTheNext(): void
    {
        $html = $this->renderForm($this->form(['property' => ['{"a": 1}', '{"b": 2}']]));

        $this->assertStringContainsString('name="node[property][0]"', $html);
        $this->assertStringContainsString('name="node[property][1]"', $html);
        $this->assertStringContainsString('collection-input--prototype" hidden disabled', $html);
        // An item of one field: a line, no block.
        $this->assertStringNotContainsString('collection-input--item--block', $html);
        // The example the item added starts from, its index still to come.
        $this->assertStringContainsString('name="node[property][__name__]"', $html);
        $this->assertStringContainsString('{&quot;name&quot;: &quot;&quot;}', $html);
    }

    public function testTheItemsAreReadBackInTheOrderPostedTheEmptyDropped(): void
    {
        $form = $this->form(['property' => ['first', 'second']]);
        $form->submit(['property' => ['0' => 'second', '1' => 'first', '2' => '', '3' => 'third']]);

        $this->assertTrue($form->isValid());
        $this->assertSame(['second', 'first', 'third'], array_values($form->getData()['property']));
    }

    public function testAnEmptyListTakesEveryItemOff(): void
    {
        $form = $this->form(['property' => ['first']]);
        // Nothing posted for it, as the drawn field and the vue send an empty list.
        $form->submit([], true);

        $this->assertSame([], array_values($form->getData()['property'] ?? []));
    }

    public function testHandedAsItsEntryItsItemsAndItsExample(): void
    {
        $form = $this->factory()->createNamedBuilder('node', FormType::class, ['property' => ['{"a": 1}'], 'limits' => [3, 5]], ['action' => '/node'])
            ->add('property', CollectionInputType::class, [
                'label' => 'Property',
                'entry_type' => TextareaInputType::class,
                'entry_options' => ['attr' => ['rows' => 4]],
                'template' => '{"name": ""}',
                'required' => false,
            ])
            ->add('limits', CollectionInputType::class, ['label' => 'Limits', 'entry_type' => NumberInputType::class, 'allow_delete' => false, 'required' => false])
            ->getForm();

        $props = $this->builder()->build($form);
        $this->rendering()->validateAgainst($this->schemas()->load('form'), $props, 'node form');

        [$property, $limits] = $props['fields'];
        $this->assertSame('collection', $property['type']);
        $this->assertSame(['type' => 'textarea', 'name' => 'property', 'label' => 'Property', 'rows' => 4], array_intersect_key($property['entry'], array_flip(['type', 'name', 'label', 'rows'])));
        $this->assertSame(['{"a": 1}'], $property['items']);
        $this->assertSame('{"name": ""}', $property['template']);
        $this->assertArrayNotHasKey('value', $property);
        $this->assertSame(['number', ['3', '5'], true, false], [$limits['entry']['type'], $limits['items'], $limits['allow_add'], $limits['allow_delete']]);
    }

    public function testGroupsAreDrawnEachItsFieldsUnderItsItemInAGroupOfItsOwn(): void
    {
        $html = $this->renderForm($this->groupsForm([['kind' => 'schedule', 'weight' => 40, 'every' => '5']]));

        $this->assertStringContainsString('name="trigger[factors][0][kind]"', $html);
        $this->assertStringContainsString('name="trigger[factors][0][every]"', $html);
        // The item added, its fields named as the others, its index to come.
        $this->assertStringContainsString('name="trigger[factors][__name__][kind]"', $html);
        // One group an item, and one for the prototype: what a row's
        // `visible_when` is read in.
        $this->assertSame(2, substr_count($html, 'data-form-group'));
        // An item of several fields is a block of its own, what is done to it
        // in the block's aside — the item drawn, and the prototype.
        $this->assertSame(2, substr_count($html, 'class="block block--compact collection-input--item collection-input--item--block"'));
        $this->assertSame(2, substr_count($html, 'class="block--aside collection-input--actions"'));
        $this->assertStringContainsString('data-visible-when="{&quot;field&quot;:&quot;kind&quot;,&quot;in&quot;:[&quot;schedule&quot;]}"', $html);
    }

    public function testGroupsAreReadBackARecordEachInTheOrderPosted(): void
    {
        $form = $this->groupsForm([['kind' => 'schedule', 'weight' => 40, 'every' => '5']]);
        $form->submit(['factors' => [
            '0' => ['kind' => 'random', 'weight' => '70', 'every' => ''],
            '1' => ['kind' => 'schedule', 'weight' => '10', 'every' => '15'],
        ]]);

        $this->assertTrue($form->isValid());
        $this->assertSame(
            [['random', 70.0, null], ['schedule', 10.0, 15.0]],
            array_map(static fn (array $factor): array => [$factor['kind'], $factor['weight'], $factor['every']], array_values($form->getData()['factors']))
        );
    }

    public function testAnErrorOnAFieldOfAnItemIsNamedAsThatFieldIsPosted(): void
    {
        $form = $this->groupsForm([]);
        $form->submit(['factors' => ['0' => ['kind' => 'random', 'weight' => '70'], '1' => ['kind' => 'schedule', 'weight' => '10', 'every' => '0']]]);

        // What a refused answer keys the error by (FormResponsePayloadBuilder),
        // and the name the vue draws that field under: said beside it.
        $this->assertSame('trigger[factors][1][every]', FormHelper::buildFullFieldName($form->get('factors')->get('1')->get('every')));
    }

    public function testGroupsAreHandedAsAnEntryOfFieldsTheirItemsRecordsAndTheItemAddedAsThePrototype(): void
    {
        $props = $this->builder()->build($this->groupsForm([['kind' => 'schedule', 'weight' => 40, 'every' => '5']]));
        $this->rendering()->validateAgainst($this->schemas()->load('form'), $props, 'trigger form');

        [$factors] = $props['fields'];
        $entry = $factors['entry'];

        $this->assertSame(['collection', 'group', 'factors', 'Factors'], [$factors['type'], $entry['type'], $entry['name'], $entry['label']]);
        $this->assertSame(['kind' => 'select', 'weight' => 'range', 'every' => 'number'], array_column($entry['fields'], 'type', 'name'));
        // A field of the group follows another of the same group.
        $this->assertSame(['field' => 'kind', 'in' => ['schedule']], $entry['fields'][2]['visible_when']);
        // The entry holds no value: the items do, a record each.
        $this->assertArrayNotHasKey('value', $entry['fields'][1]);
        $this->assertSame([['kind' => 'schedule', 'weight' => '40', 'every' => '5']], $factors['items']);
        // What an item added starts from: the prototype's data, as the drawn form adds it.
        $this->assertSame(['kind' => 'random', 'weight' => '50', 'every' => ''], $factors['template']);
    }

    private function groupsForm(array $factors)
    {
        return $this->factory()->createNamedBuilder('trigger', FormType::class, ['factors' => $factors], ['action' => '/trigger'])
            ->add('factors', CollectionInputType::class, [
                'label' => 'Factors',
                'translation_domain' => false,
                'entry_type' => FactorLikeType::class,
                'prototype_data' => ['kind' => 'random', 'weight' => 50],
                'delete_empty' => false,
                'required' => false,
            ])
            ->getForm();
    }

    private function form(array $data)
    {
        return $this->factory()->createNamedBuilder('node', FormType::class, $data)
            ->add('property', CollectionInputType::class, [
                'label' => 'Property',
                'entry_type' => TextareaInputType::class,
                'template' => '{"name": ""}',
                'required' => false,
            ])
            ->getForm();
    }

    private function builder(): FormDefinitionBuilder
    {
        return self::getContainer()->get(FormDefinitionBuilder::class);
    }

    private function schemas(): FormSchemaLoader
    {
        return self::getContainer()->get(FormSchemaLoader::class);
    }

    private function rendering(): FormRenderingService
    {
        return self::getContainer()->get(FormRenderingService::class);
    }

    private function factory(): FormFactoryInterface
    {
        return self::getContainer()->get('form.factory');
    }
}
