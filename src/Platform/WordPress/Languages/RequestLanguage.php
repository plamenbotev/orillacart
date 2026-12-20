<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Languages;

use OrillaCart\Shared\I18n\AskedLanguage;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Shared\I18n\LanguageTags;
use OrillaCart\Shared\Lifecycle\Languages;

/**
 * The language of the page a storefront call comes from (design 51). The shop's REST requests carry no language
 * of Polylang's or WPML's: the page's URL has it, the request to /wp-json does not. The storefront sends the page's
 * locale, and the call is handled in it: the shop's words, the translated names, the order's language for its
 * emails. A locale the site does not offer is not followed. A caller from outside (a shopper's agent, PLAN 1017)
 * asks by language tags instead, and is answered the same way.
 */
final readonly class RequestLanguage implements AskedLanguage
{
    public const string HEADER = 'X-OrillaCart-Locale';

    public function __construct(
        private WordPressContentLanguages $content,
        private Languages $locales,
    ) {}

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function around(?string $locale, \Closure $work): mixed
    {
        $language = $locale === null || $locale === '' || !$this->content->multilingual() ? null : $this->content->forLocale($locale);
        if ($language === null) {
            return $work();
        }

        // WordPress's locale is the language's while the call runs, also where WordPress has no files for it: the
        // order keeps it for its emails, the names are read in it.
        return $this->locales->in($language->locale, fn(): mixed => $this->content->during($language, $work));
    }

    /**
     * The work in the shop's language the tags ask for first; in the shop's own when it has none of them.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function in(string $tags, \Closure $work): mixed
    {
        $language = $this->best($tags);

        return $language === null ? $work() : $this->around($language->locale, $work);
    }

    public function best(string $tags): ?Language
    {
        return $tags === '' || !$this->content->multilingual() ? null : LanguageTags::best($tags, $this->content->languages());
    }

    /**
     * The work in the post's language: a block's preview in the editor shows the page's.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function ofPost(int $postId, \Closure $work): mixed
    {
        $code = $postId > 0 && $this->content->multilingual() ? $this->content->ofPost($postId) : null;
        foreach ($code === null ? [] : $this->content->languages() as $language) {
            if ($language->code === $code) {
                return $this->around($language->locale, $work);
            }
        }

        return $work();
    }
}
