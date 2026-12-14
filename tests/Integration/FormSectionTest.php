<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Wexample\SymfonyForms\Form\Type\TextInputType;
use Wexample\SymfonyForms\Helper\FormSectionHelper;
use Wexample\SymfonyForms\Service\FormDefinitionBuilder;
use Wexample\SymfonyForms\Tests\Traits\RendersFormsTrait;

/**
 * A form in parts (`section`) is laid the same however it is drawn: its
 * theme's rows and its definition for a vue say the same parts, in the same
 * order, each field in its own.
 */
class FormSectionTest extends KernelTestCase
{
    use RendersFormsTrait;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testFieldsFollowingOneAnotherInAPartStandTogetherAndPartsFollowingOneAnotherSideBySide(): void
    {
        $this->assertSame([
            ['field' => 'role'],
            ['zones' => [
                ['name' => 'left', 'fields' => ['left', 'left_period']],
                ['name' => 'right', 'fields' => ['right']],
            ]],
            ['field' => 'note'],
        ], FormSectionHelper::layout($this->form()->createView()));
    }

    public function testTheThemeDrawsEachPartUnderItsHeadingAmongZones(): void
    {
        $twig = self::getContainer()->get('twig');
        $twig->addGlobal('render_pass', $this->renderPass());
        $html = $twig->createTemplate('{{ form_widget(form) }}')
            ->render(['form' => $this->form()->createView()]);

        $this->assertSame(1, substr_count($html, 'class="form--zones"'));
        $this->assertSame(2, substr_count($html, 'class="form--section"'));
        $this->assertStringContainsString('data-form-section="left"', $html);
        $this->assertStringContainsString('<legend>section.left.label</legend>', $html);
        $this->assertLessThan(strpos($html, 'data-form-section="right"'), strpos($html, 'name="form[left_period]"'));
        $this->assertGreaterThan(strpos($html, '</fieldset></div>'), strpos($html, 'name="form[note]"'));
    }

    public function testTheDefinitionNamesThePartsAndTheFieldsSayTheirs(): void
    {
        $props = self::getContainer()->get(FormDefinitionBuilder::class)->build($this->form());

        $this->assertSame(['left', 'right'], array_column($props['sections'], 'name'));
        $this->assertSame(
            ['role' => null, 'left' => 'left', 'left_period' => 'left', 'right' => 'right', 'note' => null],
            array_combine(array_column($props['fields'], 'name'), array_map(static fn (array $field): ?string => $field['section'] ?? null, $props['fields']))
        );
    }

    public function testPartsAreFramedWhenTheFormSaysSoHoweverItIsDrawn(): void
    {
        $framed = $this->form(['sections_framed' => true]);
        $twig = self::getContainer()->get('twig');
        $twig->addGlobal('render_pass', $this->renderPass());
        $builder = self::getContainer()->get(FormDefinitionBuilder::class);

        $this->assertStringContainsString('class="form--zones form--zones--framed"', $twig->createTemplate('{{ form_widget(form) }}')->render(['form' => $framed->createView()]));
        $this->assertTrue($builder->build($framed)['sections_framed']);
        $this->assertArrayNotHasKey('sections_framed', $builder->build($this->form()));
    }

    public function testAFormInNoPartsSaysNone(): void
    {
        $form = self::getContainer()->get('form.factory')->createBuilder(FormType::class, null, ['action' => '/plain'])
            ->add('title', TextInputType::class, ['label' => 'Title'])
            ->getForm();

        $this->assertArrayNotHasKey('sections', self::getContainer()->get(FormDefinitionBuilder::class)->build($form));
        $this->assertArrayNotHasKey('section_layout', $form->createView()->vars);
    }

    public function testAPartHasAName(): void
    {
        $this->expectException(InvalidOptionsException::class);

        self::getContainer()->get('form.factory')->createBuilder(FormType::class)
            ->add('title', TextInputType::class, ['section' => ''])
            ->getForm();
    }

    private function form(array $options = []): FormInterface
    {
        return self::getContainer()->get('form.factory')->createBuilder(FormType::class, null, ['action' => '/condition', 'translation_domain' => false] + $options)
            ->add('role', TextInputType::class, ['label' => 'Role'])
            ->add('left', TextInputType::class, ['label' => 'Left', 'section' => 'left'])
            ->add('left_period', TextInputType::class, ['label' => 'Period', 'section' => 'left'])
            ->add('right', TextInputType::class, ['label' => 'Right', 'section' => 'right'])
            ->add('note', TextInputType::class, ['label' => 'Note', 'required' => false])
            ->getForm();
    }
}
