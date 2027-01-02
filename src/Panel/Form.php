<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use DateTimeZone;
use MusicLibrary\I18n\Languages;
use MusicLibrary\Render\Theme;
use MusicLibrary\Render\View;

/** HTML of the forms of the panel. Its methods return HTML, already escaped. */
final class Form
{
    private int $ids = 0;

    /** @param Outcome|null $outcome of the form that was sent, to mark the field with the error */
    public function __construct(
        private readonly View $view,
        private readonly string $token,
        private readonly ?Outcome $outcome = null,
    ) {
    }

    /**
     * Start of a form.
     *
     * @param string $attributes such as data-autosave: each field is saved when it changes
     */
    public function open(string $action, string $attributes = '', string $class = ''): string
    {
        return '<form method="post" enctype="multipart/form-data"' . ($class === '' ? '' : " class=\"$class\"")
            . ($attributes === '' ? '' : " $attributes") . '>' . $this->hidden('token', $this->token)
            . $this->hidden('action', $action);
    }

    public function hidden(string $name, string|int $value): string
    {
        return "<input type=\"hidden\" name=\"$name\" value=\"" . View::e($value) . '" data-keep>';
    }

    /** The button of a form that saves each field: only without JavaScript. */
    public function save(): string
    {
        return '<p class="save">' . $this->button('save', 'primary') . '</p></form>';
    }

    /** @param string $text key of panel.buttons, which has the title in <key>_title */
    public function button(string $text, string $class = '', string $attributes = ''): string
    {
        return '<button type="submit" class="btn' . ($class === '' ? '' : " $class") . "\"$attributes title=\""
            . $this->t("buttons.{$text}_title") . '">' . $this->t("buttons.$text") . '</button>';
    }

    /** Heading of a card, with its help. */
    public function head(string $card, string $more = '', int $level = 2): string
    {
        $id = 'help-' . $card;
        $title = $this->t("cards.$card.title");
        $name = $this->view->t('help.button', ['name' => $this->view->text->t("panel.cards.$card.title")]);
        return "<div class=\"sechead\"><h$level id=\"$card-h\">$title</h$level>$more<button type=\"button\" class=\"help\""
            . " popovertarget=\"$id\" aria-label=\"$name\" title=\"$name\">?</button><div id=\"$id\" popover class=\"pop\">"
            . "<p><strong>$title</strong></p><p>" . $this->t("cards.$card.help") . '</p></div></div>';
    }

    /**
     * A field with its label, and the explanation in <label>_hint when there is one.
     *
     * @param string $label key inside panel
     * @param array<string, string|int|float|bool> $attributes of the input
     */
    public function input(string $name, string $label, string|int|float|null $value, array $attributes = []): string
    {
        // A browser does not let a page choose a file.
        $html = ($attributes['type'] ?? '') === 'file' ? '' : ' value="' . View::e($value) . '"';
        return $this->field($name, $label, static fn (string $common): string => "<input$common$html"
            . self::attributes($attributes + ['type' => 'text']) . '>');
    }

    /** @param array<string, string|int|float|bool> $attributes */
    public function area(string $name, string $label, ?string $value, array $attributes = []): string
    {
        return $this->field($name, $label, static fn (string $common): string => "<textarea$common"
            . self::attributes($attributes + ['rows' => 3]) . '>' . "\n" . View::e($value) . '</textarea>');
    }

    /**
     * @param array<string|int, string|array<string, string>> $options texts by value, or by the name of their group
     * @param string|int|list<string>|null $value a list when several can be chosen
     * @param array<string, string|int|float|bool> $attributes
     */
    public function select(
        string $name,
        string $label,
        array $options,
        string|int|array|null $value,
        array $attributes = []
    ): string {
        $chosen = array_map(strval(...), (array) $value);
        $write = static function (array $options) use (&$write, $chosen): string {
            $html = '';
            foreach ($options as $option => $text) {
                $html .= is_array($text)
                    ? '<optgroup label="' . View::e($option) . "\">{$write($text)}</optgroup>"
                    : '<option value="' . View::e($option) . '"'
                        . (in_array((string) $option, $chosen, true) ? ' selected' : '') . '>' . View::e($text) . '</option>';
            }
            return $html;
        };
        $html = $write($options);
        return $this->field($name, $label, static fn (string $common): string => "<select$common"
            . self::attributes($attributes) . ">$html</select>");
    }

    /** @param string $html of the text, already escaped */
    public function check(string $name, string $html, bool $isOn, string $value = '1', string $hint = ''): string
    {
        $id = $this->id($name);
        $off = $value === '1' ? "<input type=\"hidden\" name=\"$name\" value=\"0\">" : '';
        $check = "<label class=\"check\" for=\"$id\">$off<input type=\"checkbox\" id=\"$id\" name=\"$name\" value=\""
            . View::e($value) . '"' . ($isOn ? ' checked' : '') . ($hint === '' ? '' : " aria-describedby=\"$id-hint\"")
            . "><span>$html</span></label>";
        return $hint === '' ? $check : "<div class=\"field\">$check<p class=\"hint\" id=\"$id-hint\">$hint</p></div>";
    }

    /**
     * The field of a setting, with its value.
     *
     * @param string|null $label key inside panel, when it is not the one of the setting
     * @param mixed $value when it is not the one saved
     * @param bool $isRequired when it is not always so
     */
    public function setting(string $setting, ?string $label = null, mixed $value = null, bool $isRequired = false): string
    {
        $field = Fields::find($setting);
        $name = "s[$setting]";
        $label ??= "settings.$setting";
        $value ??= $this->view->settings[$setting] ?? $field->default;
        $range = ['min' => $field->least, 'max' => $field->most];
        return match ($field->type) {
            'text' => $this->input($name, $label, $value, ['maxlength' => $field->most]
                + ($isRequired || $field->isRequired ? ['required' => true] : [])),
            'html' => $this->area($name, $label, $value, ['data-editor' => true, 'rows' => 6]),
            'code' => $this->input($name, $label, $value, ['maxlength' => 300, 'spellcheck' => 'false']),
            'words' => $this->area($name, $label, implode("\n", $value), ['rows' => 5]),
            'length' => $this->input($name, $label, Theme::relative((string) $value), ['size' => 8]),
            'whole' => $this->input($name, $label, $value, ['type' => 'number', 'required' => true] + $range),
            'decimal' => $this->input($name, $label, $value, ['type' => 'number', 'step' => 0.1, 'required' => true] + $range),
            'colour' => $this->input($name, $label, $value, ['type' => 'color']),
            'switch' => $this->check($name, $this->t($label), (bool) $value, hint: $this->hint($label)),
            'zone' => $this->input($name, $label, $value ?? 'UTC', ['list' => 'zones', 'required' => true])
                . self::suggestions('zones', DateTimeZone::listIdentifiers()),
            'choice' => $this->select($name, $label, $this->texts($label, $field->options), $value),
            'choices' => $this->checks($name, $label, $this->texts($label, $field->options), $value),
        };
    }

    /**
     * Several boxes with one title.
     *
     * @param array<string, string> $options texts by value
     * @param list<string> $chosen
     * @param string $more HTML after the boxes
     */
    public function checks(string $name, string $label, array $options, array $chosen, string $more = ''): string
    {
        $html = '';
        foreach ($options as $value => $text) {
            $html .= $this->check("{$name}[]", View::e($text), in_array($value, $chosen, true), $value);
        }
        $hint = $this->hint($label);
        return '<fieldset class="checks" data-group><legend>' . $this->t($label) . '</legend>'
            . ($hint === '' ? '' : "<p class=\"hint\">$hint</p>")
            . "<input type=\"hidden\" name=\"{$name}[]\" value=\"\">$html$more" . $this->error($name) . '</fieldset>';
    }

    /** @param iterable<string> $values */
    public static function suggestions(string $id, iterable $values): string
    {
        $html = "<datalist id=\"$id\">";
        foreach ($values as $value) {
            $html .= '<option value="' . View::e($value) . '"></option>';
        }
        return "$html</datalist>";
    }

    /** @param array<string, string|int|float> $values */
    public function t(string $key, array $values = []): string
    {
        return $this->view->t("panel.$key", $values);
    }

    /** The same, as plain text. */
    public function text(string $key): string
    {
        return $this->view->text->t("panel.$key");
    }

    /** @param callable(string): string $control gets the attributes that every control has */
    private function field(string $name, string $label, callable $control): string
    {
        $id = $this->id($name);
        $hint = $this->hint($label);
        $error = $this->error($name);
        $about = trim(($hint === '' ? '' : "$id-hint ") . ($error === '' ? '' : 'form-error'));
        return "<div class=\"field\"><label for=\"$id\">{$this->t($label)}</label>"
            . $control(" id=\"$id\" name=\"" . View::e($name) . '"' . ($about === '' ? '' : " aria-describedby=\"$about\"")
                . ($error === '' ? '' : ' aria-invalid="true"'))
            . ($hint === '' ? '' : "<p class=\"hint\" id=\"$id-hint\">$hint</p>") . $error . '</div>';
    }

    private function hint(string $label): string
    {
        return $this->view->text->has("panel.{$label}_hint") ? $this->t("{$label}_hint") : '';
    }

    /** The error of the form that was sent, when it is in this field. */
    public function error(string $name): string
    {
        return $this->outcome?->isError && $this->outcome->field === $name
            ? '<p class="error" id="form-error">' . $this->t($this->outcome->key, array_map(
                fn (mixed $v): string => is_string($v) ? $v : $this->view->text->number($v),
                $this->outcome->values
            )) . '</p>'
            : '';
    }

    /**
     * @param list<string> $options
     * @return array<string, string>
     */
    private function texts(string $label, array $options): array
    {
        $texts = [];
        foreach ($options as $option) {
            $texts[$option] = match (true) {
                isset(Languages::ALL[$option]) => Languages::ALL[$option],
                default => $this->view->text->t("panel.options.$label.$option"),
            };
        }
        return $texts;
    }

    private function id(string $name): string
    {
        return 'f' . ++$this->ids . '-' . trim((string) preg_replace('/[^a-z0-9]+/i', '-', $name), '-');
    }

    /** @param array<string, string|int|float|bool> $attributes */
    private static function attributes(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= match ($value) {
                true => " $name",
                false => '',
                default => " $name=\"" . View::e($value) . '"',
            };
        }
        return $html;
    }
}
