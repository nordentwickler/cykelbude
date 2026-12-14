<?php

namespace modules\sitemodule\controllers;

use Craft;
use craft\elements\Entry;
use craft\web\Controller;
use craft\web\View;
use yii\web\BadRequestHttpException;
use yii\web\Response;

/**
 * Generic form handler.
 *
 * Handles front-end form submissions for any form defined in config/forms.php.
 * A form posts a hidden `form` param with its handle; this controller validates
 * the configured fields, optionally stores the submission as an entry and sends
 * an admin notification plus a customer confirmation mail.
 */
class FormsController extends Controller
{
    protected array|bool|int $allowAnonymous = ['submit'];

    public function actionSubmit(): ?Response
    {
        $this->requirePostRequest();
        $request = Craft::$app->getRequest();

        $handle = $request->getRequiredBodyParam('form');
        $forms = Craft::$app->getConfig()->getConfigFromFile('forms');

        if (!isset($forms[$handle])) {
            throw new BadRequestHttpException("Unknown form: {$handle}");
        }

        $def = $forms[$handle];

        // Honeypot: if a bot filled the hidden field, fake success and bail out.
        $honeypot = $def['honeypot'] ?? null;
        if ($honeypot && $request->getBodyParam($honeypot)) {
            return $this->succeed($def);
        }

        [$values, $errors] = $this->collectAndValidate($def, $request);

        if ($errors) {
            // Re-render the current page with the errors and the entered values.
            // Craft only hands route params under `variables` to the template.
            Craft::$app->getUrlManager()->setRouteParams([
                'variables' => [
                    'formErrors' => $errors,
                    'formValues' => $values,
                    'formHandle' => $handle,
                ],
            ]);
            return null;
        }

        $values = $this->formatForOutput($def, $values);

        if (!empty($def['store'])) {
            $this->storeSubmission($def, $values);
        }

        $this->sendMails($def, $values);

        return $this->succeed($def);
    }

    /**
     * Downloads the stored submissions of one form as CSV, one column per field:
     * /actions/site-module/forms/export?form=<handle>. Control panel users only.
     */
    public function actionExport(string $form): Response
    {
        $this->requireLogin();
        $this->requirePermission('accessCp');

        $def = Craft::$app->getConfig()->getConfigFromFile('forms')[$form] ?? null;
        if (!$def || empty($def['store'])) {
            throw new BadRequestHttpException("Unknown form: {$form}");
        }

        $labels = [];
        foreach ($def['fields'] as $name => $field) {
            if (($field['summary'] ?? true) !== false) {
                $labels[] = $field['label'] ?? $name;
            }
        }

        $entries = Entry::find()
            ->section($def['store'])
            ->formName($def['name'] ?? '')
            ->status(null)
            ->orderBy(['elements.dateCreated' => SORT_ASC])
            ->all();

        // Semicolons and a BOM, so German Excel opens the file without an import dialog.
        $csv = fopen('php://temp', 'r+');
        fwrite($csv, "\xEF\xBB\xBF");
        fputcsv($csv, ['Eingegangen', ...$labels], ';', '"', '');

        foreach ($entries as $entry) {
            $row = $this->parseSummary((string)$entry->submissionData, $labels);
            $cells = [$entry->dateCreated->format('d.m.Y H:i')];
            foreach ($labels as $label) {
                $cell = $row[$label] ?? '';
                // A leading =, +, -, or @ would run as a formula in a spreadsheet.
                $cells[] = preg_match('/^[=+\-@]/', $cell) ? "'" . $cell : $cell;
            }
            fputcsv($csv, $cells, ';', '"', '');
        }

        rewind($csv);

        return $this->response->sendContentAsFile(stream_get_contents($csv), $form . '.csv', ['mimeType' => 'text/csv']);
    }

    /**
     * Reverses summarize(): "Label: value" lines back into label => value.
     * A line that starts with no known label continues the previous value.
     * shortcut: reads the stored text block, move to one field per column once
     * a form needs sums or filters in the control panel.
     */
    private function parseSummary(string $summary, array $labels): array
    {
        $row = [];
        $current = null;

        foreach (explode("\n", $summary) as $line) {
            foreach ($labels as $label) {
                if (!isset($row[$label]) && str_starts_with($line, $label . ': ')) {
                    $current = $label;
                    $row[$label] = substr($line, strlen($label) + 2);
                    continue 2;
                }
            }

            if ($current !== null) {
                $row[$current] .= "\n" . $line;
            }
        }

        return $row;
    }

    private function collectAndValidate(array $def, $request): array
    {
        $values = [];
        $errors = [];

        foreach ($def['fields'] as $name => $field) {
            // A field with `dependsOn` only exists while another field (defined
            // earlier in the config) is filled in, `'dependsOn' => 'gift'`, or has a
            // given value, `'dependsOn' => ['recipient' => 'Für eine andere Person']`.
            // Otherwise it is neither collected nor validated.
            if (isset($field['dependsOn']) && !$this->dependencyMet($field['dependsOn'], $values)) {
                $values[$name] = null;
                continue;
            }

            $value = $request->getBodyParam($name);
            if (is_string($value)) {
                $value = trim($value);
            }
            $values[$name] = $value;

            $isEmpty = ($value === null || $value === '' || $value === false || $value === []);

            if (($field['required'] ?? false) && $isEmpty) {
                $errors[$name] = $field['requiredMessage'] ?? ($field['label'] ?? $name) . ' wird benötigt.';
                continue;
            }

            if (!$isEmpty && isset($field['options']) && !in_array($value, $this->optionValues($field['options']), true)) {
                $errors[$name] = 'Bitte wähle eine der angebotenen Optionen.';
                continue;
            }

            if (!$isEmpty && ($field['type'] ?? null) === 'date' && !$this->parseDate($value)) {
                $errors[$name] = 'Bitte gib ein gültiges Datum an.';
                continue;
            }

            if (!$isEmpty && ($field['type'] ?? null) === 'number' && (!is_numeric($value) || (float)$value < ($field['min'] ?? -INF))) {
                $errors[$name] = $field['invalidMessage'] ?? 'Bitte gib eine gültige Zahl an.';
                continue;
            }

            if (!$isEmpty && ($field['type'] ?? null) === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$name] = 'Bitte gib eine gültige E-Mail-Adresse an.';
            }
        }

        return [$values, $errors];
    }

    /**
     * Turns validated values into what mails and stored submissions show. Runs
     * after validation only, so a re-rendered form keeps the raw values its
     * inputs expect, e.g. a date input needs Y-m-d.
     */
    private function formatForOutput(array $def, array $values): array
    {
        foreach ($def['fields'] as $name => $field) {
            if (($field['type'] ?? null) === 'date' && !empty($values[$name])) {
                $values[$name] = $this->parseDate($values[$name])->format('d.m.Y');
            }

            // Options given as value => label show their label.
            if (isset($field['options']) && !array_is_list($field['options']) && isset($field['options'][$values[$name] ?? ''])) {
                $values[$name] = $field['options'][$values[$name]];
            }
        }

        return $values;
    }

    /**
     * `options` is either a list of allowed values or a map of value => label.
     */
    private function optionValues(array $options): array
    {
        return array_is_list($options) ? $options : array_map('strval', array_keys($options));
    }

    /**
     * Parses the Y-m-d value a date input submits, rejecting anything else.
     */
    private function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    private function dependencyMet(string|array $dependsOn, array $values): bool
    {
        if (is_string($dependsOn)) {
            return !empty($values[$dependsOn]);
        }

        foreach ($dependsOn as $otherField => $expected) {
            if (($values[$otherField] ?? null) !== $expected) {
                return false;
            }
        }

        return true;
    }

    private function storeSubmission(array $def, array $values): void
    {
        $section = Craft::$app->getEntries()->getSectionByHandle($def['store']);
        if (!$section) {
            return;
        }

        $entryType = $section->getEntryTypes()[0] ?? null;
        if (!$entryType) {
            return;
        }

        $name = $values[$def['customer']['nameField'] ?? 'name'] ?? '';

        $entry = new Entry();
        $entry->sectionId = $section->id;
        $entry->typeId = $entryType->id;
        $entry->title = sprintf(
            '%s - %s - %s',
            $def['name'] ?? 'Anfrage',
            $name !== '' ? $name : 'Unbekannt',
            date('d.m.Y H:i')
        );
        $entry->setFieldValues([
            'formName' => $def['name'] ?? '',
            'senderEmail' => $values[$def['customer']['emailField'] ?? 'email'] ?? '',
            'submissionData' => $this->summarize($def, $values),
        ]);

        Craft::$app->getElements()->saveElement($entry);
    }

    private function sendMails(array $def, array $values): void
    {
        $mailer = Craft::$app->getMailer();
        $view = Craft::$app->getView();
        $summary = $this->summarize($def, $values);

        $customerEmail = $values[$def['customer']['emailField'] ?? 'email'] ?? null;

        // Notification to the team.
        if (!empty($def['admin']['recipients'])) {
            $adminBody = $view->renderTemplate($def['admin']['template'], [
                'def' => $def,
                'values' => $values,
                'summary' => $summary,
            ], View::TEMPLATE_MODE_SITE);

            $message = $mailer->compose()
                ->setTo($def['admin']['recipients'])
                ->setSubject($def['admin']['subject'])
                ->setHtmlBody($adminBody);

            if ($customerEmail) {
                $message->setReplyTo($customerEmail);
            }

            $message->send();
        }

        // Confirmation to the customer.
        if ($customerEmail && !empty($def['customer']['template'])) {
            $customerBody = $view->renderTemplate($def['customer']['template'], [
                'def' => $def,
                'values' => $values,
                'name' => $values[$def['customer']['nameField'] ?? 'name'] ?? '',
                'summary' => $summary,
            ], View::TEMPLATE_MODE_SITE);

            $mailer->compose()
                ->setTo($customerEmail)
                ->setSubject($def['customer']['subject'])
                ->setHtmlBody($customerBody)
                ->send();
        }
    }

    private function summarize(array $def, array $values): string
    {
        $lines = [];

        foreach ($def['fields'] as $name => $field) {
            // Felder, die explizit von der Übersicht ausgenommen sind (z. B.
            // strukturierte Rohdaten wie stopsData), überspringen.
            if (($field['summary'] ?? true) === false) {
                continue;
            }

            $value = $values[$name] ?? '';

            if ($value === '' || $value === null || $value === []) {
                continue;
            }

            if (!empty($field['boolean'])) {
                $value = 'Ja';
            }

            $lines[] = ($field['label'] ?? $name) . ': ' . (is_array($value) ? implode(', ', $value) : $value);
        }

        return implode("\n", $lines);
    }

    private function succeed(array $def): Response
    {
        Craft::$app->getSession()->setFlash(
            'formSuccess',
            $def['successMessage'] ?? 'Danke für deine Anfrage!'
        );

        return $this->redirectToPostedUrl();
    }
}
