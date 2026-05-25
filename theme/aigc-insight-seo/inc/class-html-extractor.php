<?php
class AIGC_HTML_Extractor {

    public function extract($html) {
        if (empty($html)) return [];
        $desc = $this->extract_attr($html, 'article', 'data-description');
        if (empty($desc)) {
            if (preg_match('/<div\s+class="desc">\s*<p>(.*?)<\/p>/is', $html, $m)) {
                $desc = trim(strip_tags($m[1]));
            }
            if (empty($desc)) {
                $desc = $this->extract_first_p($html);
            }
        }
        return [
            'headline'    => $this->extract_h1($html),
            'description' => $desc,
            'abstract'    => $this->extract_attr($html, 'article', 'data-abstract'),
            'keywords'    => $this->extract_attr($html, 'article', 'data-keywords'),
            'howto'       => $this->extract_howto($html),
            'faq'         => $this->extract_faq($html),
            'citations'   => $this->extract_citations($html),
            'definitions' => $this->extract_definitions($html),
            'mentions'    => $this->extract_mentions($html),
        ];
    }

    public function extract_toc($html) {
        if (empty($html)) return [];
        $clean = preg_replace('/<section[^>]*class="[^"]*(?:howto|faq|citation)-section[^"]*"[^>]*>.*?<\/section>/is', '', $html);
        preg_match_all('/<h2[^>]*\bid=["\\x27]([^"\\x27]+)["\\x27][^>]*>(.*?)<\/h2>/is', $clean, $ms, PREG_SET_ORDER);
        $toc = [];
        foreach ($ms as $m) {
            $toc[] = ['id' => $m[1], 'text' => trim(strip_tags($m[2]))];
        }
        return $toc;
    }

    public function strip_h1($html) {
        return preg_replace('/<h1[^>]*>.*?<\/h1>/is', '', $html, 1);
    }

    public function validate_structured($html) {
        $warnings = [];

        if (preg_match('/<section[^>]*class="[^"]*howto-section[^"]*"[^>]*>(.*?)<\/section>/is', $html, $hs)) {
            $howto_html = $hs[1];
            if (!preg_match('/<h2[^>]*>(.*?)<\/h2>/is', $howto_html, $hm) || !trim(strip_tags($hm[1]))) {
                $warnings[] = 'HowTo 区块缺少标题（<h2>），不会生成完整 JSON-LD';
            }
            preg_match_all('/<li[^>]*class="[^"]*howto-step[^"]*"[^>]*>(.*?)<\/li>/is', $howto_html, $steps, PREG_SET_ORDER);
            if (empty($steps)) {
                $warnings[] = 'HowTo 区块没有步骤（.howto-step），不会生成 JSON-LD';
            } else {
                foreach ($steps as $i => $step) {
                    $name = preg_match('/<strong>(.*?)<\/strong>/is', $step[1], $x) ? trim(strip_tags($x[1])) : '';
                    $text = preg_match('/<p>(.*?)<\/p>/is', $step[1], $x) ? trim(strip_tags($x[1])) : '';
                    if (!$name && !$text) {
                        $warnings[] = 'HowTo 第 ' . ($i + 1) . ' 步为空，该步骤将被跳过';
                    }
                }
            }
        }

        preg_match_all('/<div[^>]*class="[^"]*faq-question[^"]*"[^>]*>(.*?)<\/div>\s*<div[^>]*class="[^"]*faq-answer[^"]*"[^>]*>(.*?)<\/div>/is', $html, $faqs, PREG_SET_ORDER);
        foreach ($faqs as $i => $faq) {
            if (!trim(strip_tags($faq[1]))) $warnings[] = 'FAQ 第 ' . ($i + 1) . ' 条的问题文本为空';
            if (!trim(strip_tags($faq[2]))) $warnings[] = 'FAQ 第 ' . ($i + 1) . ' 条的回答文本为空';
        }

        if (preg_match('/<section[^>]*class="[^"]*citation-section[^"]*"[^>]*>(.*?)<\/section>/is', $html, $cs)) {
            preg_match_all('/<a[^>]*href=["\\x27]([^"\\x27]*)["\\x27][^>]*>(.*?)<\/a>/is', $cs[1], $links, PREG_SET_ORDER);
            foreach ($links as $i => $link) {
                if (!trim($link[1])) $warnings[] = '引用来源第 ' . ($i + 1) . ' 条的 URL 为空';
                if (!trim(strip_tags($link[2]))) $warnings[] = '引用来源第 ' . ($i + 1) . ' 条的名称为空';
            }
        }

        preg_match_all('/<p[^>]*class="[^"]*key-definition[^"]*"[^>]*data-term=["\\x27]([^"\\x27]*)["\\x27][^>]*>(.*?)<\/p>/is', $html, $defs, PREG_SET_ORDER);
        foreach ($defs as $def) {
            $term = trim($def[1]);
            $text = trim(strip_tags($def[2]));
            if (!$term) $warnings[] = '关键定义的 data-term 为空';
            if (!$text) $warnings[] = '关键定义“' . ($term ?: '未知') . '”的正文内容为空';
        }

        return $warnings;
    }

    private function extract_attr($html, $tag, $attr) {
        $p = '/<' . $tag . '[^>]*' . preg_quote($attr, '/') . '=["\\x27]([^"\\x27]*)["\\x27][^>]*>/is';
        return preg_match($p, $html, $m) ? trim($m[1]) : '';
    }

    private function extract_h1($html) {
        return preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $m) ? trim(strip_tags($m[1])) : '';
    }

    private function extract_first_p($html) {
        return preg_match('/<p[^>]*>(.*?)<\/p>/is', $html, $m) ? trim(strip_tags($m[1])) : '';
    }

    private function extract_howto($html) {
        if (!preg_match('/<section[^>]*class="[^"]*howto-section[^"]*"[^>]*>(.*?)<\/section>/is', $html, $s)) return null;
        $block = $s[0];
        $time = preg_match('/data-time=["\\x27](\d+)["\\x27]/i', $block, $tm) ? 'PT' . $tm[1] . 'M' : '';
        $name = preg_match('/<h2[^>]*>(.*?)<\/h2>/is', $block, $hm) ? trim(strip_tags($hm[1])) : '';
        $steps = [];
        preg_match_all('/<li[^>]*class="[^"]*howto-step[^"]*"[^>]*>(.*?)<\/li>/is', $block, $items, PREG_SET_ORDER);
        foreach ($items as $item) {
            $step_name = preg_match('/<strong>(.*?)<\/strong>/is', $item[1], $x) ? trim(strip_tags($x[1])) : '';
            $step_text = preg_match('/<p>(.*?)<\/p>/is', $item[1], $x) ? trim(strip_tags($x[1])) : '';
            if (!$step_name && !$step_text) continue;
            $step = ['@type' => 'HowToStep', 'position' => count($steps) + 1];
            if ($step_name) $step['name'] = $step_name;
            if ($step_text) $step['text'] = $step_text;
            $steps[] = $step;
        }
        if (empty($steps)) return null;
        $howto = ['@type' => 'HowTo', 'name' => $name, 'step' => $steps];
        if ($time) $howto['totalTime'] = $time;
        return $howto;
    }

    private function extract_faq($html) {
        preg_match_all('/<div[^>]*class="[^"]*faq-question[^"]*"[^>]*>(.*?)<\/div>\s*<div[^>]*class="[^"]*faq-answer[^"]*"[^>]*>(.*?)<\/div>/is', $html, $ms, PREG_SET_ORDER);
        if (empty($ms)) return null;
        $entities = [];
        foreach ($ms as $m) {
            $question = trim(strip_tags($m[1]));
            $answer = trim(strip_tags($m[2]));
            if (!$question || !$answer) continue;
            $entities[] = ['@type' => 'Question', 'name' => $question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer]];
        }
        return empty($entities) ? null : ['@type' => 'FAQPage', 'mainEntity' => $entities];
    }

    private function extract_citations($html) {
        if (!preg_match('/<section[^>]*class="[^"]*citation-section[^"]*"[^>]*>(.*?)<\/section>/is', $html, $s)) return [];
        preg_match_all('/<a[^>]*href=["\\x27]([^"\\x27]+)["\\x27][^>]*>(.*?)<\/a>/is', $s[1], $links, PREG_SET_ORDER);
        $citations = [];
        foreach ($links as $link) {
            $name = trim(strip_tags($link[2]));
            $url = trim($link[1]);
            if ($name && $url) $citations[] = ['@type' => 'WebPage', 'name' => $name, 'url' => $url];
        }
        return $citations;
    }

    private function extract_mentions($html) {
        preg_match_all('/<div[^>]*(?:class="[^"]*tool-card[^"]*"[^>]*data-name|data-name)=["\\x27]([^"\\x27]+)["\\x27][^>]*>(.*?)<\/div>/is', $html, $cards, PREG_SET_ORDER);
        $mentions = [];
        foreach ($cards as $card) {
            $tag_html = $card[0];
            $name = trim(strip_tags($card[1]));
            if (!$name) continue;
            $mention = ['@type' => 'Thing', 'name' => $name];
            if (preg_match('/data-url=["\\x27]([^"\\x27]+)["\\x27]/i', $tag_html, $um)) {
                $mention['url'] = trim($um[1]);
            }
            if (preg_match('/<p>(.*?)<\/p>/is', $card[2], $dm)) {
                $description = trim(strip_tags($dm[1]));
                if ($description) $mention['description'] = $description;
            }
            $mentions[] = $mention;
        }
        return $mentions;
    }

    private function extract_definitions($html) {
        preg_match_all('/<p[^>]*class="[^"]*key-definition[^"]*"[^>]*data-term=["\\x27]([^"\\x27]+)["\\x27][^>]*>(.*?)<\/p>/is', $html, $ms, PREG_SET_ORDER);
        if (empty($ms)) return [];
        $defs = [];
        foreach ($ms as $m) {
            $term = trim($m[1]);
            $text = trim(strip_tags($m[2]));
            if ($term && $text) $defs[] = ['term' => $term, 'text' => $text];
        }
        return $defs;
    }
}
