<?php

namespace Wexample\SymfonyForms\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Validator\Constraints\Length;
use Wexample\SymfonyForms\Form\Type\CheckboxInputType;
use Wexample\SymfonyForms\Form\Type\ColorInputType;
use Wexample\SymfonyForms\Form\Type\EmailInputType;
use Wexample\SymfonyForms\Form\Type\KeyValueInputType;
use Wexample\SymfonyForms\Form\Type\RadioInputType;
use Wexample\SymfonyForms\Form\Type\SearchSelectInputType;
use Wexample\SymfonyForms\Form\Type\SelectInputType;
use Wexample\SymfonyForms\Form\Type\TagsInputType;
use Wexample\SymfonyForms\Form\Type\TelInputType;
use Wexample\SymfonyForms\Form\Type\TextInputType;
use Wexample\SymfonyForms\Tests\Fixtures\App\Model\Contact;
use Wexample\SymfonyForms\Tests\Traits\RendersFormsTrait;

/**
 * The phone and checkbox inputs, the length a text field is held to, and
 * the words a menu's choices are said in.
 */
class FieldTypesTest extends KernelTestCase
{
    use RendersFormsTrait;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testATextFieldTakesItsMaxLengthFromTheMappedProperty(): void
    {
        $html = $this->renderForm($this->contactForm());

        $this->assertStringContainsString('maxlength="40"', $this->tagWithId($html, 'contact_name'));
        $this->assertStringNotContainsString('maxlength', $this->tagWithId($html, 'contact_phone'));
    }

    public function testTheShortestLengthWinsAndAnExplicitOneStays(): void
    {
        $factory = self::getContainer()->get('form.factory');

        $form = $factory->createNamedBuilder('contact', FormType::class, new Contact(), ['data_class' => Contact::class])
            ->add('name', TextInputType::class, ['constraints' => [new Length(max: 25)]])
            ->getForm();
        $this->assertStringContainsString('maxlength="25"', $this->tagWithId($this->renderForm($form), 'contact_name'));

        $form = $factory->createNamedBuilder('contact', FormType::class, null, [])
            ->add('email', EmailInputType::class, ['constraints' => [new Length(max: 80)], 'attr' => ['maxlength' => 60]])
            ->getForm();
        $this->assertStringContainsString('maxlength="60"', $this->tagWithId($this->renderForm($form), 'contact_email'));
    }

    public function testPairsAreDrawnEachUnderItsIndexAndTheNextOneBlank(): void
    {
        $form = self::getContainer()->get('form.factory')
            ->createNamedBuilder('rule', FormType::class, ['metadata' => ['lang' => 'fr']])
            ->add('metadata', KeyValueInputType::class, ['required' => false, 'label' => 'Metadata'])
            ->getForm();
        $html = $this->renderForm($form);

        $this->assertStringContainsString('name="rule[metadata][0][key]"', $html);
        $this->assertStringContainsString('value="lang"', $html);
        $this->assertStringContainsString('name="rule[metadata][0][value]"', $html);
        // The next pair, blank, posted under the next index.
        $this->assertStringContainsString('name="rule[metadata][1][key]"', $html);

        $form->submit(['metadata' => [['key' => 'lang', 'value' => 'en'], ['key' => 'channel', 'value' => 'web'], ['key' => '', 'value' => '']]]);
        $this->assertSame(['lang' => 'en', 'channel' => 'web'], $form->getData()['metadata']);
    }

    public function testTagsAreDrawnAsTheFieldsMarkersWithWhatItOffers(): void
    {
        $form = self::getContainer()->get('form.factory')
            ->createNamedBuilder('message', FormType::class, ['stamps' => ['urgent']])
            ->add('stamps', TagsInputType::class, ['required' => false, 'label' => 'Stamps', 'suggestions' => ['late'], 'suggestions_url' => '/stamps', 'tone' => 'cat-straw', 'glyph' => 'ph:bold/tag'])
            ->getForm();
        $html = $this->renderForm($form);

        // The text posted, the words joined.
        $this->assertStringContainsString('name="message[stamps]"', $html);
        $this->assertStringContainsString('value="urgent"', $html);
        $this->assertStringContainsString('marker--cat-straw', $html);
        $this->assertStringContainsString('data-suggestions-url="/stamps"', $html);
        $this->assertStringContainsString('&quot;late&quot;', $html);
    }

    public function testASearchedSelectPostsItsValueAndShowsItsLabel(): void
    {
        $form = self::getContainer()->get('form.factory')
            ->createNamedBuilder('message', FormType::class, ['type' => 'conversation'])
            ->add('type', SearchSelectInputType::class, ['label' => 'Type', 'options_url' => '/types', 'value_label' => 'Conversation'])
            ->getForm();
        $html = $this->renderForm($form);

        $this->assertStringContainsString('name="message[type]"', $html);
        $this->assertStringContainsString('value="conversation"', $html);
        $this->assertStringContainsString('data-options-url="/types"', $html);
        $this->assertMatchesRegularExpression('/select--trigger-label[^>]*>\s*Conversation/', $html);
    }

    public function testAColourIsDrawnWithItsSwatchItsHexAndItsOffers(): void
    {
        $form = self::getContainer()->get('form.factory')
            ->createNamedBuilder('theme', FormType::class, ['tint' => '#aabbcc'])
            ->add('tint', ColorInputType::class, ['label' => 'Tint', 'swatches' => ['#ff0000' => 'Red']])
            ->getForm();
        $html = $this->renderForm($form);

        $this->assertStringContainsString('name="theme[tint]"', $html);
        $this->assertStringContainsString('value="#aabbcc"', $html);
        $this->assertStringContainsString('type="color"', $html);
        $this->assertStringContainsString('data-value="#ff0000"', $html);
    }

    public function testAPhoneIsATelInput(): void
    {
        $this->assertStringContainsString('type="tel"', $this->tagWithId($this->renderForm($this->contactForm()), 'contact_phone'));
    }

    public function testACheckboxIsDrawnAndSubmittedAsOne(): void
    {
        $form = $this->contactForm();
        $html = $this->renderForm($form);

        $tag = $this->tagWithId($html, 'contact_newsletter');
        $this->assertStringContainsString('type="checkbox"', $tag);
        $this->assertStringContainsString('form--checkbox', $tag);
        $this->assertStringNotContainsString('switch', $html);

        $form->submit(['name' => 'Ada', 'phone' => '+32 470 00 00 00', 'newsletter' => '1']);
        $this->assertTrue($form->getData()->newsletter);
        $this->assertSame('+32 470 00 00 00', $form->getData()->phone);
    }

    private function contactForm()
    {
        return self::getContainer()->get('form.factory')
            ->createNamedBuilder('contact', FormType::class, new Contact(), ['data_class' => Contact::class])
            ->add('name', TextInputType::class, ['label' => false])
            ->add('phone', TelInputType::class, ['label' => false, 'required' => false])
            ->add('newsletter', CheckboxInputType::class, ['label' => false, 'required' => false])
            ->getForm();
    }

    /**
     * Symfony hands two menus offering the same values the same views of
     * their choices; each menu words its own under its own name, never the
     * other's.
     */
    public function testTwoMenusOfferingTheSameValuesEachWordTheirsUnderTheirOwnName(): void
    {
        foreach ([SelectInputType::class, RadioInputType::class] as $type) {
            $view = self::getContainer()->get('form.factory')
                ->createNamedBuilder('setting', FormType::class)
                ->add('every', $type, ['choices' => ['1h', '1d']])
                ->add('after', $type, ['choices' => ['1h', '1d']])
                ->getForm()
                ->createView();

            $this->assertSame(
                ['@form::field.every.choice.1h.label', '@form::field.every.choice.1d.label'],
                array_map(static fn ($choice): string => $choice->label, array_values($view['every']->vars['choices'])),
                $type,
            );
            $this->assertSame(
                ['@form::field.after.choice.1h.label', '@form::field.after.choice.1d.label'],
                array_map(static fn ($choice): string => $choice->label, array_values($view['after']->vars['choices'])),
                $type,
            );
        }
    }
}
