<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || defined('VPS_TESTING') || exit;

final class Impact {
    public static function evaluate(array $refs, int $total, int $unknown, array $fields, bool $complete): array {
        $counts=['read'=>0,'write'=>0,'delete'=>0,'define'=>0,'subscribe'=>0,'emit'=>0,'other'=>0];
        $files=[]; $literal=0;
        foreach ($refs as $r) {
            $op=$r['operation'];
            $counts[isset($counts[$op]) ? $op : 'other']++;
            $files[$r['file']]=true;
            if ($r['confidence']==='literal') $literal++;
        }
        $risk = $total ? (($counts['write'] || $counts['delete'] || $counts['emit'] || $counts['subscribe'] || $counts['define']) ? 'High' : 'Medium') : 'Unknown';
        if ($total>count($refs)) $risk='High'; // Conservative when evidence is paginated.
        $notes=[];
        if ($total) $notes[]='Literal/inferred references are evidence of possible impact, not proof of runtime execution.';
        else $notes[]='No matching reference was indexed. This does not establish that the change is safe.';
        if ($unknown) $notes[]="$unknown unresolved calls in this category may refer to the selected target.";
        if (!$complete) $notes[]='Scan coverage is limited by exclusions, errors or scan budgets.';
        if (count($fields)>1) $notes[]='Multiple ACF definitions match this selector; verify field keys and context.';
        if ($total>count($refs)) $notes[]='Only the first '.count($refs).' references are shown; risk is conservative.';
        $actions = $total ? [
            'Inspect the referenced files and verify whether their code paths execute.',
            'Update or replace affected references before changing the target.',
            'Run relevant staging tests, including frontend rendering and supported saves.',
        ] : ['Review unresolved calls and excluded files before deciding on a change.', 'Test the proposed change on staging.'];
        return ['risk'=>$risk,'references'=>$refs,'total'=>$total,'displayed'=>count($refs),'files_shown'=>count($files),'literal_shown'=>$literal,'unknown'=>$unknown,'operations_shown'=>$counts,'fields'=>$fields,'notes'=>$notes,'actions'=>$actions];
    }
}
