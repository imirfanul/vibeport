<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Compare three browser measurements. No URLs are fetched and no screenshots are uploaded. */
final class Visual {
    private const WIDTHS=[390,820,1440];
    public static function expires(array $test): int {
        return (int)($test['visual']['captured']??0)+3600;
    }

    public static function measurement(array $test,array $input): array {
        if (($input['schema']??null)!=='vibeport-visual-1' || ($input['page']??null)!==home_url($test['path']))
            throw new \InvalidArgumentException('Choose the Sentinel comparison for this exact site and path.');
        $at=$input['captured']??null;
        if (!is_int($at) || $at>time()+60 || $at<=time()-3600 || $at<=($test['visual']['captured']??0))
            throw new \InvalidArgumentException('Use a newer comparison captured within the last hour.');
        $baseline=$input['baseline']??null;
        if (!is_string($baseline) || !preg_match('/\A[a-f0-9]{64}\z/',$baseline) ||
            $baseline!==($test['visual']['baseline']??$baseline))
            throw new \InvalidArgumentException('Baseline changed. Review it and create a new test to accept a replacement.');
        $devices=$input['devices']??null;
        if (!is_array($devices) || !array_is_list($devices) || count($devices)!==3)
            throw new \InvalidArgumentException('Expected three viewport measurements.');
        $rows=[];
        foreach (self::WIDTHS as $index=>$width) {
            $d=$devices[$index];
            $pixels=$d['pixels']??null; $changed=$d['changed']??null; $overflow=$d['overflow']??null;
            if (($d['width']??null)!==$width || !is_int($pixels) || $pixels<1 || $pixels>50000000 ||
                !is_int($changed) || $changed<0 || $changed>$pixels || !is_int($overflow) || $overflow<0)
                throw new \InvalidArgumentException('Invalid viewport or pixel counts.');
            $rows[]=compact('width','pixels','changed','overflow');
        }
        return ['captured'=>$at,'baseline'=>$baseline,'devices'=>$rows,'page_hash'=>hash('sha256',$input['page'])];
    }

    public static function current(array $test): bool {
        return self::expires($test)>time() && ($test['visual']['page_hash']??'')===hash('sha256',home_url($test['path']));
    }

    public static function evaluate(array $test): array {
        if (!self::current($test)) return ['status'=>'inconclusive','message'=>'Import a fresh visual comparison for this page.'];
        $failed=[]; $details=[];
        foreach ($test['visual']['devices'] as $row) {
            $width=$row['width'];
            if ($row['overflow'] || $row['changed']*10000>$row['pixels']*$test['basis_points']) $failed[]=$width;
            $details[]=$width.'px '.round($row['changed']*100/$row['pixels'],3).'%'.($row['overflow']?' with overflow':'');
        }
        return ['status'=>$failed?'fail':'pass','message'=>implode(' · ',$details).'.'];
    }
}
