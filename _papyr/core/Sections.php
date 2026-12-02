<?php
declare(strict_types=1);

namespace Papyr\Core;

/**
 * Section-type discovery (ADR-004 E1).
 *
 * A section type is valid when its markup file exists: `{type}.html.twig` in a
 * loader root's `sections/` folder — the site's `_templates/sections/` and the
 * engine's `templates/sections/`, in loader order (site first). The list is the
 * allowlist sections/list.html.twig checks an author's `type` against, so a
 * value from page data never becomes part of a template path unless a file of
 * exactly that name is already there.
 *
 * Not section types: names starting with `_` (shared partials, macros, CSS),
 * `list` itself, and anything outside NAME_PATTERN (upper case, dots, slashes).
 */
final class Sections
{
    public const NAME_PATTERN = '/^[a-z0-9-]{1,40}$/';
    private const SUFFIX = '.html.twig';

    /**
     * @param string[] $templateDirs loader roots, in lookup order
     * @return string[] section types, first-seen order (site before engine), no duplicates
     */
    public static function discover(array $templateDirs): array
    {
        $types = [];
        foreach ($templateDirs as $dir) {
            $folder = rtrim($dir, '/') . '/sections';
            if (!is_dir($folder)) {
                continue;
            }
            foreach (scandir($folder) ?: [] as $file) {
                if (!str_ends_with($file, self::SUFFIX)) {
                    continue;
                }
                $type = substr($file, 0, -strlen(self::SUFFIX));
                if (self::isType($type) && is_file("$folder/$file")) {
                    $types[$type] = true;
                }
            }
        }
        return array_keys($types);
    }

    /** True for a name that may be a section type (the file still has to exist). */
    public static function isType(string $name): bool
    {
        /* The pattern already refuses '' and a leading '_'; both are spelled out
           so the rule survives someone widening the pattern. */
        return preg_match(self::NAME_PATTERN, $name) === 1
            && !str_starts_with($name, '_')
            && $name !== 'list';
    }
}
