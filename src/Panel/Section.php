<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use MusicLibrary\Render\Request;

/** One section of the panel. */
abstract class Section
{
    public function __construct(protected readonly Desk $desk)
    {
    }

    /**
     * @return array<string, mixed> template (in templates/panel/), title and the variables of the template
     */
    abstract public function show(Request $request): array;

    /** @param string $action name of the form */
    public function act(string $action, Request $request): Outcome
    {
        return $action === 'settings' ? $this->desk->saveSettings($request->form) : Outcome::error('form');
    }

    /** @return array{name: string, type: string, content: string}|null what ?file= in the address downloads */
    public function file(Request $request): ?array
    {
        return null;
    }

    protected function t(string $key): string
    {
        return $this->desk->t($key);
    }

    /** Number of a page of a list, from the address. */
    protected static function pageNumber(Request $request): int
    {
        return max(1, (int) $request->text('page'));
    }
}
