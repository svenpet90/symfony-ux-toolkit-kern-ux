<?php

declare(strict_types=1);

namespace KernUx\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * Boots the kit through a real Symfony + TwigComponent stack and:
 *  - compiles every component template (catches syntax / unknown-function bugs),
 *  - renders every example (catches runtime rendering bugs),
 *  - asserts the KERN markup produced for a few representative components.
 */
final class ComponentRenderTest extends KernelTestCase
{
    private const ROOT = __DIR__.'/..';

    protected function tearDown(): void
    {
        parent::tearDown();

        // Booting the kernel registers a Symfony exception handler that is not
        // removed on shutdown; restore it so PHPUnit does not flag the test as
        // risky ("did not remove its own exception handlers").
        restore_exception_handler();
    }

    private static function twig(): Environment
    {
        self::bootKernel();

        return self::getContainer()->get('twig');
    }

    /**
     * Compiling a template exercises its syntax and every Twig function/filter
     * it references (e.g. `html_cva`), without needing to supply props.
     */
    #[DataProvider('componentTemplates')]
    public function testComponentTemplateCompiles(string $twigName): void
    {
        self::twig()->load($twigName);

        $this->addToAssertionCount(1);
    }

    #[DataProvider('exampleTemplates')]
    public function testExampleRenders(string $file): void
    {
        $html = self::twig()->createTemplate((string) file_get_contents($file))->render();

        self::assertNotSame('', trim($html), 'Example rendered empty output');
    }

    public function testButtonRendersVariantAndSize(): void
    {
        $html = $this->render('<twig:Button variant="secondary" size="x-small">Klick</twig:Button>');

        self::assertStringContainsString('class="kern-btn kern-btn--secondary kern-btn--x-small"', $html);
        self::assertStringContainsString('<span class="kern-label">Klick</span>', $html);
    }

    public function testHeadingRendersSizeClass(): void
    {
        $html = $this->render('<twig:Heading size="x-large" as="h1">Titel</twig:Heading>');

        self::assertStringContainsString('<h1 class="kern-heading-x-large"', $html);
    }

    public function testButtonRendersIconAsSiblingOfTheLabel(): void
    {
        // KERN expects icon and label side by side, not the icon inside the label.
        $html = $this->render('<twig:Button variant="secondary" icon="edit">Bearbeiten</twig:Button>');

        self::assertStringContainsString(
            '<span class="kern-icon kern-icon--edit" aria-hidden="true"></span><span class="kern-label">Bearbeiten</span>',
            $html,
        );
    }

    public function testIconOnlyButtonPutsScreenReaderClassOnTheLabel(): void
    {
        // KERN-UX 2.10.1 only treats a button as icon-only when no .kern-label
        // outside .kern-sr-only remains, so the class must sit on the label itself.
        $html = $this->render('<twig:Button size="x-small" icon="content-copy" srOnly="true">Kopieren</twig:Button>');

        self::assertStringContainsString('<span class="kern-label kern-sr-only">Kopieren</span>', $html);
        self::assertDoesNotMatchRegularExpression('#class="kern-label"[^>]*>[^<]*<span class="kern-sr-only#', $html);
    }

    public function testIconOnlyOnMobileUsesTheMobileScreenReaderClass(): void
    {
        $html = $this->render('<twig:Button icon="content-copy" srOnlyMobile="true">Kopieren</twig:Button>');

        self::assertStringContainsString('<span class="kern-label kern-sr-only-mobile">Kopieren</span>', $html);
    }

    public function testButtonWithoutIconKeepsItsPreviousMarkup(): void
    {
        $html = $this->render('<twig:Button>Klick</twig:Button>');

        self::assertStringNotContainsString('kern-icon', $html);
        self::assertStringContainsString('<span class="kern-label">Klick</span>', $html);
    }

    public function testNavbarWrapsTheListInALabelledNavigation(): void
    {
        // KERN puts the list inside a <nav> whose label tells navigations apart.
        $html = $this->render('<twig:Navbar label="Hauptnavigation"><twig:Navbar:Item href="/a">A</twig:Navbar:Item></twig:Navbar>');

        self::assertMatchesRegularExpression('#<nav aria-label="Hauptnavigation"\\s*>\\s*<ul class="kern-navbar"#', $html);
    }

    public function testNavbarRendersVerticalModifiers(): void
    {
        $html = $this->render('<twig:Navbar label="Seite" vertical="true" verticalIconSpace="true"><twig:Navbar:Item href="/a">A</twig:Navbar:Item></twig:Navbar>');

        self::assertStringContainsString('class="kern-navbar kern-navbar--vertical kern-navbar--vertical-icon-space"', $html);
    }

    public function testCurrentNavbarItemIsMarkedVisuallyAndForAssistiveTechnology(): void
    {
        // Both at once, so the current page is never marked for sighted users only.
        $html = $this->render('<twig:Navbar:Item href="/a" current="true">A</twig:Navbar:Item>');

        self::assertStringContainsString('kern-navbar__link--current', $html);
        self::assertStringContainsString('aria-current="page"', $html);
    }

    public function testNavbarItemIsNotCurrentByDefault(): void
    {
        $html = $this->render('<twig:Navbar:Item href="/a">A</twig:Navbar:Item>');

        self::assertStringNotContainsString('kern-navbar__link--current', $html);
        self::assertStringNotContainsString('aria-current', $html);
    }

    public function testNavbarItemRendersIconBeforeTheLabel(): void
    {
        $html = $this->render('<twig:Navbar:Item href="/a" icon="calendar-today">Termin</twig:Navbar:Item>');

        self::assertStringContainsString(
            '<span class="kern-icon kern-icon--calendar-today" aria-hidden="true"></span><span class="kern-label">Termin</span>',
            $html,
        );
    }

    public function testNavbarPutsExtraAttributesOnTheNavigation(): void
    {
        // An id or aria-labelledby belongs to the landmark; the class modifies the list.
        $html = $this->render('<twig:Navbar label="Haupt" id="main-nav" class="site-nav"><twig:Navbar:Item href="/a">A</twig:Navbar:Item></twig:Navbar>');

        self::assertMatchesRegularExpression('#<nav aria-label="Haupt"\\s+id="main-nav"\\s*>#', $html);
        self::assertStringContainsString('<ul class="kern-navbar site-nav">', $html);
    }

    public function testHeaderDrawsTheDividerWhenAsked(): void
    {
        $html = $this->render('<twig:Header borderBottom="true">X</twig:Header>');

        self::assertStringContainsString('<header class="kern-header kern-header--border-bottom', $html);
    }

    public function testHeaderHasNoDividerByDefault(): void
    {
        $html = $this->render('<twig:Header>X</twig:Header>');

        self::assertStringNotContainsString('kern-header--border-bottom', $html);
    }

    public function testBadgeRendersVariantAndIcon(): void
    {
        $html = $this->render('<twig:Badge variant="info" icon="info">Info</twig:Badge>');

        self::assertStringContainsString('kern-badge kern-badge--info', $html);
        self::assertStringContainsString('<span class="kern-icon kern-icon--info" aria-hidden="true"></span>', $html);
    }

    public function testTextInputRendersFullErrorState(): void
    {
        $html = $this->render('<twig:Text name="familienname" label="Familienname" hint="Wie im Ausweis" error="Pflichtfeld" />');

        self::assertStringContainsString('kern-form-input kern-form-input--error', $html);
        self::assertStringContainsString('kern-form-input__input--error', $html);
        self::assertStringContainsString('aria-invalid="true"', $html);
        self::assertStringContainsString('aria-describedby="familienname-hint familienname-error"', $html);
        self::assertStringContainsString('<p class="kern-error" id="familienname-error">', $html);
    }

    public function testTableSubComponentsResolve(): void
    {
        $html = $this->render(<<<'TWIG'
            <twig:Table title="Zeiten">
                <twig:Table:Body>
                    <twig:Table:Row>
                        <twig:Table:Cell variant="numeric">08:00</twig:Table:Cell>
                    </twig:Table:Row>
                </twig:Table:Body>
            </twig:Table>
            TWIG);

        self::assertStringContainsString('<table class="kern-table"', $html);
        self::assertStringContainsString('<caption class="kern-title">Zeiten</caption>', $html);
        self::assertStringContainsString('class="kern-table__cell kern-table__cell--numeric"', $html);
    }

    public function testLinkUsesRenamedSmallModifier(): void
    {
        $html = $this->render('<twig:Link href="#" size="small" noVisitedState="true">Klein</twig:Link>');

        // KERN-UX 2.7 renamed the `x-small` link modifier to `small`.
        self::assertStringContainsString('kern-link--small', $html);
        self::assertStringNotContainsString('kern-link--x-small', $html);
        self::assertStringContainsString('kern-link--no-visited-state', $html);
    }

    public function testSummaryPlacesNumberInsideTitleWrapper(): void
    {
        $html = $this->render('<twig:Summary number="1" title="Angaben zur Person" id="s1" />');

        // KERN-UX 2.7 moved kern-number into the h3 (kern-summary__title-wrapper).
        self::assertMatchesRegularExpression(
            '#<h3 class="kern-title kern-title--small kern-summary__title-wrapper" id="s1">\s*<span class="kern-number">1</span><span>Angaben zur Person</span>#',
            $html,
        );
    }

    public function testTaskListItemUsesContentWrapper(): void
    {
        $html = $this->render(<<<'TWIG'
            <twig:TaskList title="Antrag">
                <twig:TaskList:Item number="1" title="Angaben zur Person" id="t1">
                    <twig:Badge variant="success" size="small">Erledigt</twig:Badge>
                </twig:TaskList:Item>
            </twig:TaskList>
            TWIG);

        // KERN-UX 2.7 wraps the number + text inside the link (kern-task-list__content-wrapper).
        self::assertStringContainsString('kern-link kern-link--stretched kern-task-list__content-wrapper', $html);
        self::assertMatchesRegularExpression(
            '#kern-task-list__content-wrapper"[^>]*>\s*<span class="kern-number">1</span><span>Angaben zur Person</span>#',
            $html,
        );
    }

    public function testHgroupRenders(): void
    {
        $html = $this->render('<twig:Hgroup><twig:Title>Titel</twig:Title></twig:Hgroup>');

        self::assertStringContainsString('<hgroup class="kern-hgroup', $html);
    }

    #[DataProvider('buttonSizes')]
    public function testButtonRendersEverySizeModifier(string $size): void
    {
        $html = $this->render(sprintf('<twig:Button size="%s">Klick</twig:Button>', $size));

        self::assertStringContainsString(sprintf('class="kern-btn kern-btn--primary kern-btn--%s"', $size), $html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function buttonSizes(): array
    {
        // KERN-UX 2.8 added small, large and x-large next to the existing x-small.
        return [
            'x-small' => ['x-small'],
            'small' => ['small'],
            'large' => ['large'],
            'x-large' => ['x-large'],
        ];
    }

    public function testLabelRendersSubtleModifier(): void
    {
        // kern-label--subtle was added in KERN-UX 2.8.
        $html = $this->render('<twig:Label subtle="true">Hinweis</twig:Label>');

        self::assertStringContainsString('<span class="kern-label kern-label--subtle"', $html);
    }

    public function testLabelCombinesSizeAndSubtle(): void
    {
        $html = $this->render('<twig:Label size="small" subtle="true">Hinweis</twig:Label>');

        self::assertStringContainsString('kern-label kern-label--small kern-label--subtle', $html);
    }

    public function testDetailsRendersKernMarkup(): void
    {
        // The Details component was introduced in KERN-UX 2.8.
        $html = $this->render('<twig:Details title="Details zur Frist" open="true"><p class="kern-body">Inhalt</p></twig:Details>');

        self::assertStringContainsString('<details class="kern-details', $html);
        self::assertStringContainsString(' open', $html);
        self::assertMatchesRegularExpression(
            '#<summary class="kern-details__header">\s*<span class="kern-title kern-title--small">Details zur Frist</span>\s*</summary>#',
            $html,
        );
        self::assertStringContainsString('<div class="kern-details__body">', $html);
    }

    public function testDetailsIsClosedByDefault(): void
    {
        $html = $this->render('<twig:Details title="Hilfetext">Inhalt</twig:Details>');

        self::assertStringNotContainsString(' open', $html);
    }

    public function testDetailsSummaryUsesTitleClass(): void
    {
        // KERN styles .kern-title inside kern-details__header; .kern-label is not
        // referenced by the details CSS at all.
        $html = $this->render('<twig:Details title="Frist">Inhalt</twig:Details>');

        self::assertStringContainsString('<span class="kern-title kern-title--small">Frist</span>', $html);
        self::assertStringNotContainsString('kern-label', $html);
    }

    public function testDetailsGroupRenders(): void
    {
        // kern-details-group was added in KERN-UX 2.9.
        $html = $this->render('<twig:Details:Group><twig:Details title="A">1</twig:Details></twig:Details:Group>');

        self::assertStringContainsString('<div class="kern-details-group', $html);
        self::assertStringContainsString('<details class="kern-details', $html);
    }

    public function testAlertTitleDefaultsToParagraph(): void
    {
        // KERN-UX 2.9: an alert title without following content is not a heading
        // (BITV 9.1.3.1a), so it must not render a heading element or role.
        $html = $this->render('<twig:Alert:Title>Hinweis</twig:Alert:Title>');

        self::assertStringContainsString('<p class="kern-title', $html);
        self::assertStringNotContainsString('role="heading"', $html);
    }

    public function testAlertTitleStillAllowsAHeadingWhenItStructuresContent(): void
    {
        $html = $this->render('<twig:Alert:Title as="h2">Hinweis</twig:Alert:Title>');

        self::assertStringContainsString('<h2 class="kern-title', $html);
    }

    #[DataProvider('inputWidths')]
    public function testInputRendersWidthModifierOnTheControl(string $width): void
    {
        // KERN-UX 2.9 added 5/10/20/30 next to the existing 2 and 4. The modifier
        // belongs on the control, not on the surrounding kern-form-input wrapper.
        $html = $this->render(sprintf('<twig:Text label="L" name="n" width="%s" />', $width));

        self::assertStringContainsString(
            sprintf('class="kern-form-input__input kern-form-input__input--width-%s"', $width),
            $html,
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function inputWidths(): array
    {
        return array_combine(
            $widths = ['2', '4', '5', '10', '20', '30'],
            array_map(static fn (string $w): array => [$w], $widths),
        );
    }

    public function testInputWidthCombinesWithErrorState(): void
    {
        $html = $this->render('<twig:Text label="L" name="n" error="e" width="5" />');

        self::assertStringContainsString(
            'kern-form-input__input kern-form-input__input--error kern-form-input__input--width-5',
            $html,
        );
    }

    public function testTextareaSupportsWidthModifier(): void
    {
        $html = $this->render('<twig:Textarea label="L" name="n" width="20" />');

        self::assertStringContainsString('kern-form-input__input--width-20', $html);
    }

    private function render(string $template): string
    {
        return self::twig()->createTemplate($template)->render();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function componentTemplates(): array
    {
        $cases = [];
        foreach (glob(self::ROOT.'/*/templates/components/*.html.twig') ?: [] as $file) {
            $cases[self::twigName($file)] = [self::twigName($file)];
        }
        foreach (glob(self::ROOT.'/*/templates/components/*/*.html.twig') ?: [] as $file) {
            $cases[self::twigName($file)] = [self::twigName($file)];
        }

        return $cases;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function exampleTemplates(): array
    {
        $cases = [];
        foreach (glob(self::ROOT.'/*/examples/*.html.twig') ?: [] as $file) {
            $component = basename(\dirname($file, 2));
            $cases[$component.'/'.basename($file)] = [$file];
        }

        return $cases;
    }

    private static function twigName(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $marker = '/templates/';

        return substr($file, strrpos($file, $marker) + \strlen($marker));
    }
}
