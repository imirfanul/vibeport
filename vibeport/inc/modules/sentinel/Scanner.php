<?php
namespace VibePort\Sentinel;

defined('ABSPATH') || defined('VPS_TESTING') || exit;

/**
 * Token-based, conservative reference extractor. Never executes source files.
 * This is intentionally not a full PHP AST or symbol resolver.
 */
final class Scanner {
    public const INDEX_VERSION='tokens-5';
    private const APIS = [
        'get_field' => ['acf', 'read'], 'get_fields' => ['acf', 'dynamic-read'],
        'the_field' => ['acf', 'read'], 'get_field_object' => ['acf', 'read'],
        'get_sub_field' => ['acf', 'read'], 'the_sub_field' => ['acf', 'read'],
        'have_rows' => ['acf', 'read'], 'get_sub_field_object' => ['acf', 'read'],
        'update_field' => ['acf', 'write'], 'update_sub_field' => ['acf', 'write'],
        'delete_field' => ['acf', 'delete'], 'delete_sub_field' => ['acf', 'delete'],
        'add_row' => ['acf', 'write'], 'update_row' => ['acf', 'write'],
        'delete_row' => ['acf', 'delete'],
        'get_option' => ['option', 'read'], 'update_option' => ['option', 'write'],
        'add_option' => ['option', 'write'], 'delete_option' => ['option', 'delete'],
        'get_site_option' => ['site-option', 'read'], 'update_site_option' => ['site-option', 'write'],
        'get_post_meta' => ['post-meta', 'read', 1], 'update_post_meta' => ['post-meta', 'write', 1],
        'add_post_meta' => ['post-meta', 'write', 1], 'delete_post_meta' => ['post-meta', 'delete', 1],
        'add_action' => ['hook', 'subscribe'], 'add_filter' => ['hook', 'subscribe'],
        'do_action' => ['hook', 'emit'], 'apply_filters' => ['hook', 'emit'],
        'remove_action' => ['hook', 'remove'], 'remove_filter' => ['hook', 'remove'],
        'add_shortcode' => ['shortcode', 'define'], 'remove_shortcode' => ['shortcode', 'remove'],
        'shortcode_exists' => ['shortcode', 'read'],
        'register_post_type' => ['post-type', 'define'], 'post_type_exists' => ['post-type', 'read'],
        'register_taxonomy' => ['taxonomy', 'define'], 'taxonomy_exists' => ['taxonomy', 'read'],
        'get_term_meta' => ['term-meta', 'read', 1], 'update_term_meta' => ['term-meta', 'write', 1],
        'register_block_type' => ['block', 'define'],
    ];
    public static function extract(string $source, string $file, int $limit = 2000): array {
        $tokens = token_get_all($source);
        $tokens = array_values(array_filter($tokens, static function ($t) {
            return !is_array($t) || !in_array($t[0], [T_WHITESPACE,T_COMMENT,T_DOC_COMMENT], true);
        }));
        $out = []; $truncated = false;
        $namespace = false; $n = count($tokens);
        // Only top-level global functions and methods on named, global classes.
        $class=''; $pendingClass='';
        $depth=0; $owner=''; $pending=null; $nested=null; $arrow=false;
        for ($i=0; $i<$n; $i++) {
            $t = $tokens[$i];
            if ($t==='{' || (is_array($t) && in_array($t[0],[T_CURLY_OPEN,T_DOLLAR_OPEN_CURLY_BRACES],true))) {
                $depth++;
                if ($depth===1 && $pendingClass!=='') {
                    $class=$pendingClass;
                    $pendingClass='';
                }
                if ($pending!==null && $t==='{') {
                    if ($depth===($class!==''?2:1)) $owner=$pending;
                    elseif ($nested===null) $nested=$depth;
                    $pending=null;
                }
            }
            if ($t==='}') {
                if ($nested===$depth) $nested=null;
                $depth=max(0,$depth-1);
                if ($depth===0 || ($class!=='' && $depth===1)) { $owner=''; $arrow=false; }
                if (!$depth) $class='';
            }
            if ($t===';') { $pending=null; $arrow=false; }
            if (!is_array($t)) continue;
            if ($t[0]===T_FN) $arrow=true;
            if ($t[0]===T_CLASS && !$namespace && !$depth && ($tokens[$i+1][0]??null)===T_STRING) {
                $pendingClass=self::callback($tokens[$i+1][1]);
            }
            if ($t[0]===T_FUNCTION) {
                $next=$tokens[$i+1]??null;
                $pending=(!$namespace && $depth===($class!==''?1:0) && is_array($next) && $next[0]===T_STRING)
                    ? self::callback(($class!==''?$class.'::':'').$next[1]) : '';
            }
            if ($t[0] === T_NAMESPACE) { $namespace = ($tokens[$i+1] ?? null) !== '{'; continue; }
            if (!in_array($t[0], [T_STRING,T_NAME_FULLY_QUALIFIED], true)) continue;
            $name = strtolower(ltrim($t[1], '\\'));
            if (!isset(self::APIS[$name]) || ($tokens[$i+1] ?? null) !== '(') continue;
            $prev = $tokens[$i-1] ?? null;
            if ($prev === '&') $prev = $tokens[$i-2] ?? null;
            if (is_array($prev) && in_array($prev[0], [T_FUNCTION,T_NEW,T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON,T_NS_SEPARATOR,T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG,T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG], true)) continue;
            if (count($out) >= $limit) { $truncated = true; break; }
            [$type,$operation] = self::APIS[$name];
            $position = self::APIS[$name][2] ?? 0;
            $arg = self::argument($tokens, $i+2, $position);
            $symbol = $operation === 'dynamic-read' ? null : self::literal($arg);
            $confidence = $symbol === null ? 'unresolved' : ($namespace && $t[0] !== T_NAME_FULLY_QUALIFIED ? 'inferred' : 'literal');
            $callback='';
            if ($operation==='subscribe' && $symbol!==null) {
                $callback=self::registration(self::argument($tokens,$i+2,1),$namespace,$class);
            } elseif (in_array($operation,['write','delete','emit'],true) && $nested===null && !$arrow && $pending===null) {
                $callback=$owner;
            }
            $out[] = [
                'callback'=>$callback,
                'kind'=>$type, 'symbol'=>$symbol ?? '', 'operation'=>$operation,
                'api'=>$name, 'file'=>$file, 'line'=>$t[2], 'confidence'=>$confidence
            ];
        }
        return ['references'=>$out,'truncated'=>$truncated];
    }

    private static function callback(string $name): string {
        return strlen($name)<=160 && preg_match('/\A[A-Za-z_]\w*(?:::[A-Za-z_]\w*)?\z/',$name) ? strtolower($name) : '';
    }

    private static function registration(array $arg,bool $namespace,string $class): string {
        $literal=self::literal($arg);
        if ($literal!==null) return self::callback($literal);
        // Resolve only literal arrays, never object expressions or late static binding.
        if (($arg[0]??null)==='[' && end($arg)===']') $parts=array_slice($arg,1,-1);
        elseif (($arg[0][0]??null)===T_ARRAY && ($arg[1]??null)==='(' && end($arg)===')') $parts=array_slice($arg,2,-1);
        else return '';
        if (end($parts)===',') array_pop($parts);
        $method=self::literal([array_pop($parts)]);
        if (!$method || array_pop($parts)!==',') return '';
        $owner=self::literal($parts);
        if (!$namespace && count($parts)===3 && $parts[0][0]===T_STRING && $parts[1][0]===T_DOUBLE_COLON && $parts[2][0]===T_CLASS) {
            $owner=$parts[0][1];
            if (strtolower($owner)==='parent') return '';
            if (strtolower($owner)==='self') $owner=$class;
        }
        return $owner ? self::callback($owner.'::'.$method) : '';
    }

    private static function argument(array $tokens, int $start, int $position): array {
        $depth=0; $arg=0; $result=[];
        for ($i=$start, $n=count($tokens); $i<$n; $i++) {
            $t=$tokens[$i];
            if ($depth===0 && ($t===',' || $t===')')) {
                if ($arg === $position) return $result;
                if ($t === ')') return [];
                $arg++; $result=[]; continue;
            }
            if (in_array($t, ['(', '[', '{'], true)) $depth++;
            elseif (in_array($t, [')',']','}'], true)) $depth--;
            if ($arg === $position) $result[]=$t;
        }
        return [];
    }

    private static function literal(array $arg): ?string {
        // Only a single literal string. Concatenations, named args and variables remain unknown.
        if (count($arg)!==1 || !is_array($arg[0]) || $arg[0][0]!==T_CONSTANT_ENCAPSED_STRING) return null;
        $raw=$arg[0][1];
        $value=substr($raw,1,-1);
        // Only identifier-like literals; do not retain arbitrary text or quoted secrets/snippets.
        if (!preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_.:\/-]{0,159}\z/D', $value)) return null;
        return $value;
    }
}
