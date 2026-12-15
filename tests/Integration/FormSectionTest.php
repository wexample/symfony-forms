<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Wexample\SymfonyForms\Form\Type\KnobInputType;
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

    public function testALabelNotShownIsStillDrawnAndSaidSoHoweverTheFormIsDrawn(): void
    {
        $form = self::getContainer()->get('form.factory')->createBuilder(FormType::class, null, ['action' => '/factor', 'translation_domain' => false])
            ->add('kind', TextInputType::class, ['label' => 'Kind', 'label_hidden' => true])
            ->add('weight', TextInputType::class, ['label' => 'Weight'])
            ->getForm();
        $twig = self::getContainer()->get('twig');
        $twig->addGlobal('render_pass', $this->renderPass());
        $html = $twig->createTemplate('{{ form_widget(form) }}')->render(['form' => $form->createView()]);

        // Its row says so, once; the label is in the page all the same.
        $this->assertSame(1, substr_count($html, 'form--group--label-hidden'));
        $this->assertMatchesRegularExpression('/form--group--label-hidden.*?<label[^>]*>Kind<\/label>/s', $html);

        [$kind, $weight] = self::getContainer()->get(FormDefinitionBuilder::class)->build($form)['fields'];
        $this->assertSame(['Kind', true], [$kind['label'], $kind['label_hidden']]);
        $this->assertArrayNotHasKey('label_hidden', $weight);
    }

    public function testAKnobIsDrawnWithItsHelpInItsTooltipNotUnderIt(): void
    {
        $form = self::getContainer()->get('form.factory')->createBuilder(FormType::class, null, ['action' => '/mix', 'translation_domain' => false])
            ->add('balance', KnobInputType::class, ['label' => 'Pan', 'help' => 'Left or right.', 'min' => -100, 'max' => 100, 'origin' => 0, 'data' => 50])
            ->add('note', TextInputType::class, ['label' => 'Note', 'help' => 'Said under it.', 'required' => false])
            ->getForm();
        $twig = self::getContainer()->get('twig');
        $twig->addGlobal('render_pass', $this->renderPass());
        $html = $twig->createTemplate('{{ form_widget(form) }}')->render(['form' => $form->createView()]);

        $this->assertStringContainsString('role="slider"', $html);
        $this->assertStringContainsString('data-tooltip="Left or right."', $html);
        $this->assertStringContainsString('data-tooltip-title="Pan"', $html);
        $this->assertStringContainsString('name="form[balance]" value="50"', $html);
        // From the middle, to the right: a quarter of its sweep, from the top.
        $this->assertStringContainsString('--knob-angle: 67.5deg; --knob-arc-start: 0deg; --knob-arc-sweep: 67.5deg', $html);
        // Its help its tooltip's only; another field's under it as ever.
        $this->assertSame(1, substr_count($html, 'class="form--help"'));
        $this->assertStringContainsString('Said under it.', $html);
    }

    public function testAMiniKnobIsItsRingAloneItsValueTypedInStill(): void
    {
        $form = self::getContainer()->get('form.factory')->createBuilder(FormType::class, null, ['action' => '/mix', 'translation_domain' => false])
            ->add('send', KnobInputType::class, ['label' => 'Send', 'mini' => true, 'data' => 20])
            ->add('gain', KnobInputType::class, ['label' => 'Gain', 'data' => 20])
            ->getForm();
        $twig = self::getContainer()->get('twig');
        $twig->addGlobal('render_pass', $this->renderPass());
        $html = $twig->createTemplate('{{ form_widget(form) }}')->render(['form' => $form->createView()]);

        $this->assertSame(1, substr_count($html, 'knob-input--mini'));
        // Its ring alone: one knob drawn inside its ring, the other's.
        $this->assertSame(1, substr_count($html, 'class="knob-input--body"'));
        // Each its entry, its value typed in, named as the knob is.
        $this->assertSame(2, substr_count($html, 'class="knob-input--entry"'));
        $this->assertStringContainsString('aria-labelledby="form_send_label" hidden', $html);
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

    private function form(): FormInterface
    {
        return self::getContainer()->get('form.factory')->createBuilder(FormType::class, null, ['action' => '/condition', 'translation_domain' => false])
            ->add('role', TextInputType::class, ['label' => 'Role'])
            ->add('left', TextInputType::class, ['label' => 'Left', 'section' => 'left'])
            ->add('left_period', TextInputType::class, ['label' => 'Period', 'section' => 'left'])
            ->add('right', TextInputType::class, ['label' => 'Right', 'section' => 'right'])
            ->add('note', TextInputType::class, ['label' => 'Note', 'required' => false])
            ->getForm();
    }
}
