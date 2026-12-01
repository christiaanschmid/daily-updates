<?php

namespace App\Sync;

use App\Models\DailyUpdate;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Collection;

/**
 * Combines two versions of the same day's log so nothing written on either side is
 * lost.
 *
 * With only the two versions, as in sync: everything in the first stays as it is,
 * and whatever the second adds goes below it. A bullet added to a list on either
 * side joins that list, rather than the whole list being repeated.
 *
 * With the version both started from too, as in an open editor: each side's
 * changes since then are applied, bullet by bullet, so an edited bullet replaces
 * the old one where it was and a deleted one stays deleted. Where both sides
 * changed the same bullets differently, both are kept, the other side's first.
 *
 * Nested bullets count on their own in both cases, so a change to one sub-bullet
 * never repeats the bullet it sits under, or its other sub-bullets.
 */
class LogMerge
{
    public const SECTIONS = ['done', 'up_next'];

    /**
     * The sections of an incoming log that have something in them.
     *
     * @param  array<string, mixed>  $incoming
     * @return array<string, string>
     */
    public static function sections(array $incoming): array
    {
        $sections = [];

        foreach (self::SECTIONS as $section) {
            $html = DailyUpdate::sanitize($incoming[$section] ?? null);

            if (filled(strip_tags((string) $html))) {
                $sections[$section] = (string) $html;
            }
        }

        return $sections;
    }

    /**
     * Add the incoming notes to a log, below what it already has. Leaves the log unsaved.
     *
     * @param  array<string, mixed>  $incoming
     */
    public static function into(DailyUpdate $log, array $incoming): void
    {
        foreach (self::sections($incoming) as $section => $html) {
            $combined = self::html($log->{$section}, $html);

            if ($combined !== $log->{$section}) {
                $log->{$section} = $combined;
            }
        }
    }

    /**
     * One section's HTML from two versions: the first as it is, plus what only the second has.
     */
    public static function html(?string $first, ?string $second): ?string
    {
        if (blank(strip_tags((string) $second)) || str_contains((string) $first, (string) $second)) {
            return $first;
        }

        if (blank(strip_tags((string) $first))) {
            return $second;
        }

        $document = new DOMDocument;
        $body = self::body($document, (string) $first);
        $incoming = self::body($document, (string) $second);

        if ($body === null || $incoming === null) {
            return $first.$second;
        }

        foreach (iterator_to_array($incoming->childNodes) as $node) {
            $html = $document->saveHTML($node);

            if ($html !== false && self::childrenHtml($document, $body)->contains($html)) {
                continue;
            }

            $list = self::isList($node) ? self::lastChildList($body, $node->tagName) : null;

            if ($list === null) {
                $body->appendChild($node);

                continue;
            }

            // The same kind of list on both sides: add its new bullets to the existing one.
            self::mergeList($document, $list, $node);
        }

        return self::childrenHtml($document, $body)->implode('');
    }

    /**
     * One section's HTML from the version both sides started from, this side's
     * version and the other side's.
     */
    public static function threeWay(?string $base, ?string $mine, ?string $theirs): ?string
    {
        if ($mine === $base || $mine === $theirs) {
            return $theirs;
        }

        if ($theirs === $base) {
            return $mine;
        }

        $merged = self::diff3(self::units($base), self::units($mine), self::units($theirs));

        return $merged === [] ? null : self::fromUnits($merged);
    }

    /**
     * A section as a list of units: each bullet, at any depth, and each other
     * top-level block, as its HTML. A bullet's unit is its own content without its
     * nested lists, and starts with the path of list tags down to it (such as
     * "ul/ul"), so the lists can be rebuilt. Editing a nested bullet then changes
     * only its own unit, not the bullet it sits under.
     *
     * @return list<string>
     */
    protected static function units(?string $html): array
    {
        if (blank(strip_tags((string) $html))) {
            return [];
        }

        $document = new DOMDocument;
        $body = self::body($document, (string) $html);
        $units = [];

        foreach ($body->childNodes ?? [] as $node) {
            if (self::isList($node)) {
                self::listUnits($document, $node, [$node->tagName], $units);

                continue;
            }

            $units[] = ':'.$document->saveHTML($node);
        }

        return $units;
    }

    /**
     * @param  list<string>  $path
     * @param  list<string>  $units
     */
    protected static function listUnits(DOMDocument $document, DOMElement $list, array $path, array &$units): void
    {
        foreach ($list->childNodes as $item) {
            if (! $item instanceof DOMElement || $item->tagName !== 'li') {
                continue;
            }

            $units[] = implode('/', $path).':'.self::ownHtml($document, $item);

            foreach ($item->childNodes as $child) {
                if (self::isList($child)) {
                    self::listUnits($document, $child, [...$path, $child->tagName], $units);
                }
            }
        }
    }

    /**
     * @param  list<string>  $units
     */
    protected static function fromUnits(array $units): string
    {
        $html = '';
        // The lists open around the current bullet, outermost first; each has an open bullet.
        $open = [];

        $close = function (int $depth) use (&$html, &$open) {
            while (count($open) > $depth) {
                $html .= '</li></'.array_pop($open).'>';
            }
        };

        foreach ($units as $unit) {
            [$path, $unitHtml] = explode(':', $unit, 2);

            if ($path === '') {
                $close(0);
                $html .= $unitHtml;

                continue;
            }

            $path = explode('/', $path);
            $shared = 0;

            while ($shared < count($path) && $shared < count($open) && $open[$shared] === $path[$shared]) {
                $shared++;
            }

            if ($shared === count($path)) {
                // A sibling in an open list: finish the bullet before it.
                $close($shared);
                $html .= '</li>';
            } else {
                $close($shared);

                for ($depth = $shared; $depth < count($path); $depth++) {
                    // A bullet whose parent is gone still needs a bullet to sit in.
                    if ($depth > $shared) {
                        $html .= '<li>';
                    }

                    $html .= "<{$path[$depth]}>";
                    $open[] = $path[$depth];
                }
            }

            // The bullet stays open, for any nested list under it.
            $html .= substr($unitHtml, 0, -strlen('</li>'));
        }

        $close(0);

        return $html;
    }

    /**
     * Three-way merge of unit lists. The parts unchanged on both sides stay in
     * place; between them, a part changed on one side takes that side's version.
     *
     * @param  list<string>  $base
     * @param  list<string>  $mine
     * @param  list<string>  $theirs
     * @return list<string>
     */
    protected static function diff3(array $base, array $mine, array $theirs): array
    {
        $inMine = self::matches($base, $mine);
        $inTheirs = self::matches($base, $theirs);
        $merged = [];
        [$b, $m, $t] = [0, 0, 0];

        while (true) {
            // The next unit of the base that both sides still have.
            $stable = null;

            for ($i = $b; $i < count($base); $i++) {
                if (isset($inMine[$i], $inTheirs[$i])) {
                    $stable = $i;

                    break;
                }
            }

            $mineEnd = $stable === null ? count($mine) : $inMine[$stable];
            $theirsEnd = $stable === null ? count($theirs) : $inTheirs[$stable];

            $merged = [...$merged, ...self::resolve(
                array_slice($base, $b, ($stable ?? count($base)) - $b),
                array_slice($mine, $m, $mineEnd - $m),
                array_slice($theirs, $t, $theirsEnd - $t),
            )];

            if ($stable === null) {
                return $merged;
            }

            $merged[] = $base[$stable];
            [$b, $m, $t] = [$stable + 1, $mineEnd + 1, $theirsEnd + 1];
        }
    }

    /**
     * One stretch between unchanged units.
     *
     * @param  list<string>  $base
     * @param  list<string>  $mine
     * @param  list<string>  $theirs
     * @return list<string>
     */
    protected static function resolve(array $base, array $mine, array $theirs): array
    {
        if ($mine === $base || $mine === $theirs) {
            return $theirs;
        }

        if ($theirs === $base) {
            return $mine;
        }

        // Both changed it: the other side's version without what this side deleted, and
        // with what this side added where its first deleted unit was, so an edited
        // bullet stays in its place; otherwise at the end. A bullet edited differently
        // on each side is kept twice.
        $added = array_values(array_filter($mine, fn (string $unit) => ! in_array($unit, $base, true) && ! in_array($unit, $theirs, true)));
        $merged = [];

        foreach ($theirs as $unit) {
            if (in_array($unit, $base, true) && ! in_array($unit, $mine, true)) {
                array_push($merged, ...$added);
                $added = [];

                continue;
            }

            $merged[] = $unit;
        }

        return [...$merged, ...$added];
    }

    /**
     * Which unit of $to each unit of $from matches, by their longest common subsequence.
     *
     * @param  list<string>  $from
     * @param  list<string>  $to
     * @return array<int, int>
     */
    protected static function matches(array $from, array $to): array
    {
        $rows = count($from);
        $columns = count($to);
        $lengths = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));

        for ($i = $rows - 1; $i >= 0; $i--) {
            for ($j = $columns - 1; $j >= 0; $j--) {
                $lengths[$i][$j] = $from[$i] === $to[$j]
                    ? $lengths[$i + 1][$j + 1] + 1
                    : max($lengths[$i + 1][$j], $lengths[$i][$j + 1]);
            }
        }

        $matches = [];
        [$i, $j] = [0, 0];

        while ($i < $rows && $j < $columns) {
            if ($from[$i] === $to[$j]) {
                $matches[$i++] = $j++;
            } elseif ($lengths[$i + 1][$j] >= $lengths[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $matches;
    }

    /**
     * Add the bullets of one list to another. A bullet that is already there, by its
     * own content, isn't added again: its nested bullets are merged into it instead.
     */
    protected static function mergeList(DOMDocument $document, DOMElement $into, DOMElement $from): void
    {
        foreach (iterator_to_array($from->childNodes) as $item) {
            $itemHtml = $document->saveHTML($item);

            if ($itemHtml !== false && self::childrenHtml($document, $into)->contains($itemHtml)) {
                continue;
            }

            $existing = $item instanceof DOMElement && $item->tagName === 'li'
                ? self::itemWithOwnHtml($document, $into, self::ownHtml($document, $item))
                : null;

            if ($existing === null) {
                $into->appendChild($item);

                continue;
            }

            foreach (iterator_to_array($item->childNodes) as $child) {
                if (! self::isList($child)) {
                    continue;
                }

                $nested = self::lastChildList($existing, $child->tagName);
                $nested === null ? $existing->appendChild($child) : self::mergeList($document, $nested, $child);
            }
        }
    }

    protected static function itemWithOwnHtml(DOMDocument $document, DOMElement $list, string $ownHtml): ?DOMElement
    {
        foreach ($list->childNodes as $item) {
            if ($item instanceof DOMElement && $item->tagName === 'li' && self::ownHtml($document, $item) === $ownHtml) {
                return $item;
            }
        }

        return null;
    }

    /**
     * A bullet's HTML without its nested lists.
     */
    protected static function ownHtml(DOMDocument $document, DOMElement $item): string
    {
        $copy = $item->cloneNode(true);

        foreach (iterator_to_array($copy->childNodes) as $child) {
            if (self::isList($child) || ($child->nodeType === XML_TEXT_NODE && trim($child->textContent) === '')) {
                $copy->removeChild($child);
            }
        }

        return (string) $document->saveHTML($copy);
    }

    /**
     * @phpstan-assert-if-true DOMElement $node
     */
    protected static function isList(DOMNode $node): bool
    {
        return $node instanceof DOMElement && in_array($node->tagName, ['ul', 'ol'], true);
    }

    protected static function body(DOMDocument $document, string $html): ?DOMElement
    {
        $parsed = new DOMDocument;
        $parsed->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>', LIBXML_NOERROR | LIBXML_NOWARNING);

        $body = $parsed->getElementsByTagName('body')->item(0);

        if ($body === null) {
            return null;
        }

        $wrapper = $document->createElement('div');

        foreach ($body->childNodes as $child) {
            // Whitespace between blocks isn't content, and would make equal blocks look different.
            if ($child->nodeType === XML_TEXT_NODE && trim($child->textContent) === '') {
                continue;
            }

            $wrapper->appendChild($document->importNode($child, true));
        }

        return $wrapper;
    }

    /**
     * @return Collection<int, string>
     */
    protected static function childrenHtml(DOMDocument $document, DOMNode $parent): Collection
    {
        return collect(iterator_to_array($parent->childNodes))
            ->reject(fn (DOMNode $child) => $child->nodeType === XML_TEXT_NODE && trim($child->textContent) === '')
            ->map(fn (DOMNode $child) => (string) $document->saveHTML($child))
            ->values();
    }

    protected static function lastChildList(DOMElement $parent, string $tag): ?DOMElement
    {
        $lists = collect(iterator_to_array($parent->childNodes))
            ->filter(fn (DOMNode $child) => $child instanceof DOMElement && $child->tagName === $tag);

        return $lists->last();
    }
}
