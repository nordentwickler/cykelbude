<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\elements\Entry;
use craft\elements\User;

/**
 * Creates the landing page for the membership workshop ("Mitgliederwerkstatt")
 * as a disabled entry in "Seiten", so the team can review it, set the final
 * name and slug in the control panel, and then enable it.
 */
class m261214_120000_create_membership_workshop_page extends Migration
{
    private const SLUG = 'zusammenschrauben';

    private const CROWDFUNDING_URL = 'https://www.goodcrowd.org/cykelbude-solidarische-fahrradkultur-in-rostock';

    public function safeUp(): bool
    {
        $section = Craft::$app->getEntries()->getSectionByHandle('pages');
        $pageType = Craft::$app->getEntries()->getEntryTypeByHandle('pages');

        if (!$section || !$pageType || Entry::find()->section('pages')->slug(self::SLUG)->status(null)->exists()) {
            return true;
        }

        $page = new Entry();
        $page->sectionId = $section->id;
        $page->typeId = $pageType->id;
        $page->authorId = User::find()->admin()->orderBy('id')->one()?->id;
        $page->title = 'Mitgliederwerkstatt';
        $page->slug = self::SLUG;
        $page->enabled = false;
        $page->setFieldValues([
            'headline' => 'Cykelbude [br]Zusammenschrauben',
            'contentMatrix' => $this->blocks([
                ['type' => 'text', 'fields' => [
                    'text' => '<p><strong>Du zahlst einen Beitrag, wir reparieren dein Rad.</strong> Im Februar 2027 eröffnet die Cykelbude eine Mitgliederwerkstatt in Rostock. Solidarisch und ohne versteckte Kosten.</p>'
                        . '<p>Die Beiträge aller Mitglieder tragen Miete, Strom, und faire Löhne. So können wir langfristig planen.</p>',
                ]],
                ['type' => 'grid', 'fields' => [
                    'headline' => 'So funktioniert es',
                    'gridElements' => $this->blocks([
                        ['type' => 'gridElement', 'fields' => [
                            'headline' => 'Beitrag wählen',
                            'text' => '<p>Du entscheidest selbst, wie viel du beiträgst.</p>',
                        ]],
                        ['type' => 'gridElement', 'fields' => [
                            'headline' => 'Rad vorbeibringen',
                            'text' => '<p>Wir besprechen gemeinsam, was gemacht werden soll. Die Reparatur kostet nichts extra.</p>',
                        ]],
                        ['type' => 'gridElement', 'fields' => [
                            'headline' => 'Ersatzteile',
                            'text' => '<p>Nicht im Beitrag enthalten. Wir besprechen vorab, was nötig ist.</p>',
                        ]],
                        ['type' => 'gridElement', 'fields' => [
                            'headline' => 'Solidarisch',
                            'text' => '<p>Wer mehr gibt, ermöglicht anderen eine gute Werkstatt.</p>',
                        ]],
                    ]),
                ]],
                ['type' => 'text', 'fields' => [
                    'headline' => 'Ein Ort, der wachsen soll',
                    'text' => '<p>Wir träumen von einem offenen, sozialen Ort rund ums Fahrrad: Bar, Workshops, Selbsthilfe, Schrauber*innenstammtisch, FLINTA*-only-Slots, und gemeinsame Ausfahrten.</p>',
                ]],
                ['type' => 'text', 'fields' => [
                    'headline' => 'Lieber tausend Freund*innen im Rücken als eine Bank im Nacken',
                    'text' => '<p>Damit wir ohne Kredite und ohne finanziellen Druck starten können, brauchen wir euch. Du kannst uns auf zwei Wegen unterstützen.</p>',
                ]],
                ['type' => 'grid', 'fields' => [
                    'gridElements' => $this->blocks([
                        ['type' => 'gridElement', 'fields' => [
                            'headline' => 'Einmalig unterstützen',
                            'text' => '<p>Du findest die Idee gut, weißt aber noch nicht, ob du die Werkstatt nutzen wirst? Hilf uns mit einer Spende beim Start.</p>',
                        ]],
                        ['type' => 'gridElement', 'fields' => [
                            'headline' => 'Mitglied werden',
                            'text' => '<p>Du willst dein Rad ab Februar zu uns bringen? Sag uns unverbindlich, mit welchem Beitrag du dabei bist.</p>',
                        ]],
                    ]),
                ]],
                ['type' => 'text', 'fields' => [
                    'headline' => 'Was machen wir mit dem Geld aus dem Crowdfunding?',
                    'text' => '<ul>'
                        . '<li><strong>5.000 €:</strong> Ausstattung für einen Werkstattplatz und erste Ersatzteile.</li>'
                        . '<li><strong>Weitere 5.000 €:</strong> unser Mietanteil für 2027.</li>'
                        . '<li><strong>Je weitere 2.000 €:</strong> Beitrag zur Anstellung unseres Zweiradmechatronikers Leon, 20 Stunden pro Woche.</li>'
                        . '</ul>',
                ]],
                ['type' => 'form', 'fields' => [
                    'headline' => 'Ich will dabei sein',
                    'formHandle' => 'membership',
                ]],
                ['type' => 'form', 'fields' => [
                    'headline' => 'Ich will erstmal nur gucken',
                    'simpleText' => 'Hier kannst du dich für unseren Newsletter anmelden.',
                    'formHandle' => 'newsletter',
                ]],
                ['type' => 'accordion', 'fields' => [
                    'headline' => 'Häufige Fragen',
                    'accordionElements' => $this->blocks([
                        ['type' => 'accordionElement', 'title' => 'Was bekomme ich für meinen Beitrag?', 'fields' => [
                            'text' => '<p>Du wirst Mitglied und trägst gemeinsam mit vielen anderen die Werkstatt als Ganzes: Miete, Strom, und vor allem die Löhne. So können wir langfristig planen, unabhängig von saisonaler Auslastung.</p><p>Dafür reparieren wir dein Rad, ohne dass du für die einzelne Reparatur zahlst. Ersatzteile kommen dazu, das besprechen wir vorab mit dir. Wir wollen dir möglichst günstige Preise bieten, im besten Fall so günstig wie im Onlineshop, nur ohne Versand und mit Beratung vor Ort.</p>',
                        ]],
                        ['type' => 'accordionElement', 'title' => 'Woher weiß ich, welcher Beitrag zu mir passt?', 'fields' => [
                            'text' => '<p>Das entscheidest du selbst. Der Beitragsrechner im Formular hilft dir bei der Einschätzung.</p>',
                        ]],
                        ['type' => 'accordionElement', 'title' => 'Ich kann nur wenig zahlen. Kann ich trotzdem mitmachen?', 'fields' => [
                            'text' => '<p>Ja. Dafür ist der freie Beitrag da: Wer mehr geben kann, ermöglicht anderen den Zugang zur Werkstatt und damit zu günstiger Mobilität.</p>',
                        ]],
                        ['type' => 'accordionElement', 'title' => 'Ich habe das Formular ausgefüllt. Wie geht es jetzt weiter?', 'fields' => [
                            'text' => '<p>Wir melden uns in der zweiten Januarhälfte bei dir und klären die Formalitäten.</p>',
                        ]],
                    ]),
                ]],
            ]),
        ]);

        if (!Craft::$app->getElements()->saveElement($page)) {
            echo 'Could not save the page: ' . implode(', ', $page->getFirstErrors()) . PHP_EOL;
            return false;
        }

        return $this->addButton($page, 'Einmalig unterstützen', self::CROWDFUNDING_URL, 'Zum Crowdfunding')
            && $this->addButton($page, 'Mitglied werden', '#mitmachen', 'Zum Formular');
    }

    public function safeDown(): bool
    {
        $page = Entry::find()->section('pages')->slug(self::SLUG)->status(null)->one();

        return !$page || Craft::$app->getElements()->deleteElement($page);
    }

    /**
     * Turns a list of blocks into the value a Matrix field expects for new entries.
     */
    private function blocks(array $blocks): array
    {
        $value = ['entries' => [], 'sortOrder' => []];

        foreach ($blocks as $index => $block) {
            $key = 'new' . ($index + 1);
            $value['entries'][$key] = $block;
            $value['sortOrder'][] = $key;
        }

        return $value;
    }

    /**
     * Appends a button to the tile with the given headline. A button in a rich
     * text field is an entry of its own, referenced from the HTML by id, so it
     * can only be added once the tile exists.
     */
    private function addButton(Entry $page, string $tileHeadline, string $url, string $label): bool
    {
        $elements = Craft::$app->getElements();
        $textField = Craft::$app->getFields()->getFieldByHandle('text');
        $buttonType = Craft::$app->getEntries()->getEntryTypeByHandle('button');

        foreach ($page->contentMatrix->status(null)->type('grid')->all() as $grid) {
            $tile = $grid->gridElements->status(null)->headline($tileHeadline)->one();
            if (!$tile) {
                continue;
            }

            $button = new Entry();
            $button->fieldId = $textField->id;
            $button->typeId = $buttonType->id;
            $button->siteId = $tile->siteId;
            $button->setOwner($tile);
            $button->setFieldValue('button', ['type' => 'url', 'value' => $url, 'label' => $label]);

            if (!$elements->saveElement($button)) {
                echo 'Could not save the button: ' . implode(', ', $button->getFirstErrors()) . PHP_EOL;
                return false;
            }

            $tile->setFieldValue('text', $tile->text . '<craft-entry data-entry-id="' . $button->id . '">&nbsp;</craft-entry>');

            return $elements->saveElement($tile);
        }

        echo "Tile not found: {$tileHeadline}" . PHP_EOL;

        return false;
    }
}
