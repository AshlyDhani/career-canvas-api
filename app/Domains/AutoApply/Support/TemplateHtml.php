<?php

namespace App\Domains\AutoApply\Support;

/**
 * A job seeker's own CV or cover letter as an HTML document: made safe to
 * print on the server, cut into the part the writer may change, and put back
 * together.
 *
 * The document is somebody else's markup and it is opened by a browser on our
 * server, so two things stand between it and the machine. `clean()` takes out
 * what a printed page never needs (scripts, frames, forms, links to other
 * files, `<meta>` redirects). `printable()` then puts a content security
 * policy in front of everything, under which the browser loads nothing but
 * inline styles and pictures carried inside the document: whatever `clean()`
 * might miss still cannot read a file or call out. The markup is otherwise
 * left byte for byte as it was, because the design is the person's own.
 */
final class TemplateHtml
{
    /** Elements removed with everything inside them. */
    private const REMOVED_WHOLE = ['script', 'iframe', 'object', 'noscript', 'template', 'frameset', 'applet'];

    /** Elements whose tags are removed (they have no content, or their content stays). */
    private const REMOVED_TAGS = ['meta', 'base', 'link', 'embed', 'frame', 'form', 'input', 'button', 'textarea', 'select', 'portal'];

    public static function clean(string $html): string
    {
        // Bytes no HTML document has a use for, and that hide a tag from a pattern.
        $html = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $html) ?? $html;
        $html = preg_replace('/<!--.*?-->/s', '', $html) ?? $html;
        $html = preg_replace('/<!doctype[^>]*>/i', '', $html) ?? $html;

        foreach (self::REMOVED_WHOLE as $tag) {
            $html = preg_replace('~<'.$tag.'(?=[\s/>])[^>]*>.*?</'.$tag.'\s*>~is', '', $html) ?? $html;
            $html = preg_replace('~</?'.$tag.'(?=[\s/>])[^>]*>?~i', '', $html) ?? $html;
        }

        foreach (self::REMOVED_TAGS as $tag) {
            $html = preg_replace('~</?'.$tag.'(?=[\s/>])[^>]*>?~i', '', $html) ?? $html;
        }

        // Event handlers, and addresses that run code or leave the document.
        $html = preg_replace('~\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $html) ?? $html;
        // A link may open a web page, write an email or dial a number: nothing else.
        $html = preg_replace_callback(
            '~\b(href|xlink:href|action|formaction)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i',
            function (array $m): string {
                $address = trim(html_entity_decode(trim($m[2], '"\''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                return preg_match('~^(?:https?://|mailto:|tel:|#)~i', $address) === 1 ? $m[0] : $m[1].'="#"';
            },
            $html,
        ) ?? $html;
        $html = preg_replace('~@import\b[^;]*;?~i', '', $html) ?? $html;
        // A picture is carried inside the document or named by its file: never fetched from an address or a path.
        $html = preg_replace_callback(
            '~\b(src|srcset|poster|background|data)\s*=\s*("[^"]*"|\'[^\']*\')~i',
            function (array $m): string {
                $address = trim(trim($m[2], '"\''));

                return preg_match('~^data:image/~i', $address) === 1 || preg_match('~^(?:\./)?[\w][\w .()\-]*\.\w{2,5}$~', $address) === 1 ? $m[0] : $m[1].'=""';
            },
            $html,
        ) ?? $html;

        return trim($html);
    }

    /**
     * The document ready for the browser that prints it: the policy first, the
     * pictures the template names carried inside it, and (for our own check)
     * a count of the boxes whose text no longer fits them.
     *
     * @param  array<string, string>  $pictures  file name => data URI
     */
    public static function printable(string $html, array $pictures = [], ?string $nonce = null): string
    {
        $html = self::clean($html);

        foreach ($pictures as $name => $data) {
            foreach (['"', "'"] as $quote) {
                $html = str_replace([$quote.$name.$quote, $quote.'./'.$name.$quote], $quote.$data.$quote, $html);
            }
            $html = str_replace(['url('.$name.')', 'url(./'.$name.')'], 'url('.$data.')', $html);
        }

        $policy = "default-src 'none'; img-src data:; font-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'"
            .($nonce !== null ? "; script-src 'nonce-{$nonce}'" : '');

        $head = '<!DOCTYPE html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="'.$policy.'">';

        return $head.$html.($nonce !== null ? self::fitCheck($nonce) : '');
    }

    /**
     * A page of fixed size hides what does not fit it. This counts the boxes
     * in which a line of text or a picture really is cut off (a box that is
     * only a few pixels of padding too tall is not), and leaves the number on
     * the document for the renderer to read.
     */
    private static function fitCheck(string $nonce): string
    {
        return '<script nonce="'.$nonce.'">addEventListener("load",function(){var n=0,a=document.querySelectorAll("body *"),g=document.createRange();'
            .'for(var i=0;i<a.length;i++){var e=a[i],s=getComputedStyle(e);'
            .'if((s.overflowY!=="hidden"&&s.overflowY!=="clip")||e.clientHeight<=150||e.scrollHeight-e.clientHeight<=2){continue}'
            .'var edge=e.getBoundingClientRect().bottom+2,cut=false,w=document.createTreeWalker(e,NodeFilter.SHOW_TEXT),t,k,q;'
            .'while(!cut&&(t=w.nextNode())){if(!t.nodeValue.trim()){continue}g.selectNodeContents(t);q=g.getClientRects();'
            .'for(k=0;k<q.length;k++){if(q[k].height>0&&q[k].bottom>edge){cut=true;break}}}'
            .'if(!cut){q=e.querySelectorAll("img,svg");for(k=0;k<q.length;k++){var b=q[k].getBoundingClientRect();if(b.height>0&&b.bottom>edge){cut=true;break}}}'
            .'if(cut){n++}}'
            .'document.documentElement.setAttribute("data-clipped",String(n))});</script>';
    }

    /**
     * Take the pictures a template carries inside it out of it, leaving a file
     * name where each was: the writer then reads a short document, not
     * megabytes of picture data.
     *
     * @return array{html: string, pictures: array<string, string>} file name => data URI
     */
    public static function detach(string $html): array
    {
        $pictures = [];

        $out = preg_replace_callback(
            '~data:image/(png|jpe?g|gif|webp|svg\+xml);base64,[A-Za-z0-9+/=\s]++~i',
            function (array $m) use (&$pictures): string {
                $data = preg_replace('/\s+/', '', $m[0]) ?? $m[0];
                $kind = strtolower($m[1]);
                $name = 'picture-'.substr(sha1($data), 0, 10).'.'.match ($kind) {
                    'jpeg' => 'jpg', 'svg+xml' => 'svg', default => $kind,
                };
                $pictures[$name] = $data;

                return $name;
            },
            $html,
        );

        return ['html' => $out ?? $html, 'pictures' => $out === null ? [] : $pictures];
    }

    /** What is inside `<body>`: the part of a template the writer reads and changes. */
    public static function body(string $html): string
    {
        return preg_match('~<body\b[^>]*>(.*)</body\s*>~is', $html, $m) === 1 ? trim($m[1]) : trim($html);
    }

    /** The template with new contents for its `<body>`, the head and styles untouched. */
    public static function withBody(string $html, string $body): string
    {
        $body = self::clean($body);
        // A whole document where the inside of one was asked for.
        $body = self::body($body);
        $body = preg_replace('~</?(?:html|head|body)\b[^>]*>~i', '', $body) ?? $body;
        $body = preg_replace('~<(style|title)\b[^>]*>.*?</\1\s*>~is', '', $body) ?? $body;

        if (preg_match('~(<body\b[^>]*>)(.*)(</body\s*>)~is', $html, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return $body;
        }

        return substr($html, 0, $m[2][1])."\n".trim($body)."\n".substr($html, $m[3][1]);
    }

    /**
     * Replace pieces of text in the template. A piece that is not there, or is
     * there more than once, is left alone: better an untouched line than the
     * wrong one changed.
     *
     * @param  array<int, array{find?: mixed, replace?: mixed}>  $edits
     * @return array{html: string, applied: int, missed: int}
     */
    public static function applyEdits(string $html, array $edits): array
    {
        $applied = 0;
        $missed = 0;

        foreach ($edits as $edit) {
            $find = is_string($edit['find'] ?? null) ? $edit['find'] : '';
            $replace = is_string($edit['replace'] ?? null) ? $edit['replace'] : null;

            if (trim($find) === '' || $replace === null || $find === $replace) {
                continue;
            }

            if (substr_count($html, $find) !== 1) {
                $missed++;

                continue;
            }

            $html = str_replace($find, self::clean($replace), $html);
            $applied++;
        }

        return ['html' => $html, 'applied' => $applied, 'missed' => $missed];
    }

    /** The file names of pictures a template points at: `src="photo.jpg"`, not a web address or data. */
    public static function pictureNames(string $html): array
    {
        preg_match_all('~\bsrc\s*=\s*["\']([^"\']+)["\']~i', $html, $src);
        preg_match_all('~url\(\s*["\']?([^"\')]+)["\']?\s*\)~i', $html, $url);

        $names = array_filter(array_merge($src[1], $url[1]), fn (string $name) => preg_match('~^(?:data:|https?:|//|#)~i', $name) !== 1);

        return array_values(array_unique(array_map(fn (string $name) => preg_replace('~^\./~', '', trim($name)), $names)));
    }
}
