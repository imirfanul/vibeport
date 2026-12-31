<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Imported browser results expire just like screenshot comparisons. */
final class Journey {
    const STEPS=['journey_cart'=>['product','cart','checkout'],'journey_form'=>['required','accepted']];
    public static function init(): void {
        // Explicitly opted-in disposable installations only. Suppression covers all mail on this fixture.
        if (!defined('VIBEPORT_DISPOSABLE_JOURNEYS') || VIBEPORT_DISPOSABLE_JOURNEYS!==true ||
            !in_array(wp_get_environment_type(),['local','development'],true) ||
            wp_parse_url(home_url(),PHP_URL_HOST)!=='127.0.0.1') return;
        add_filter('pre_wp_mail','__return_true',PHP_INT_MAX);
        add_filter('wpcf7_skip_mail','__return_true',PHP_INT_MAX);
        add_action('send_headers',static function(){
            if (!\VibePort\config()['paused']) header('X-VibePort-Fixture: journeys-v1');
        });
    }
    public static function measurement(array $test,array $input): array {
        $type=$test['type'];
        if (($input['schema']??null)!=='vibeport-journey-1' || ($input['type']??null)!==$type ||
            ($input['page']??null)!==home_url($test['path']) || !isset(self::STEPS[$type]))
            throw new \InvalidArgumentException('Choose the browser result for this exact page and test type.');
        $at=$input['captured']??null;
        if (!is_int($at) || $at>time()+60 || $at<=time()-3600 || $at<=($test['visual']['captured']??0))
            throw new \InvalidArgumentException('Use a newer result from the last hour.');
        $steps=$input['steps']??null;
        if (!is_array($steps) || array_keys($steps)!==self::STEPS[$type])
            throw new \InvalidArgumentException('Unexpected browser checks.');
        foreach ($steps as $ok) if (!is_bool($ok)) throw new \InvalidArgumentException('Expected boolean checks.');
        return ['captured'=>$at,'page_hash'=>hash('sha256',$input['page']),'steps'=>$steps];
    }
    public static function evaluate(array $test): array {
        if (!Visual::current($test)) return ['status'=>'inconclusive','message'=>'Import a fresh browser result.'];
        foreach ($test['visual']['steps'] as $step=>$ok)
            if (!$ok) return ['status'=>'fail','message'=>'Browser check failed at '.$step.'.'];
        return ['status'=>'pass','message'=>$test['type']==='journey_cart'?'Cart and checkout loaded. No order placed.':'Required fields rejected an empty submission and accepted test data.'];
    }
}
