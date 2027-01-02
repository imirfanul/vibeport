<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

final class Admin {
    private const KINDS=['acf','option','site-option','post-meta','term-meta','hook','shortcode','post-type','taxonomy','block'];
    public static function init(): void {
        add_action('rest_api_init',[self::class,'routes']);
    }
    public static function enqueue(): void {
        if (!self::allowed() && !Reviewer::allowed()) return;
        wp_enqueue_style('vps-admin',plugins_url('assets/sentinel/admin.css',\VibePort\FILE),[],\VibePort\VERSION);
        wp_enqueue_script('vps-admin',plugins_url('assets/sentinel/admin.js',\VibePort\FILE),[],\VibePort\VERSION,true);
        wp_localize_script('vps-admin','VPS_CONFIG',['reviewOnly'=>!self::allowed(),'version'=>\VibePort\VERSION,'root'=>esc_url_raw(rest_url('vibeport/v1/sentinel/')),'nonce'=>wp_create_nonce('wp_rest'),'paused'=>(bool)\VibePort\config()['paused']]);
    }
    public static function allowed(): bool { return \VibePort\role_ok(wp_get_current_user()); }
    public static function routes(): void {
        $ns='vibeport/v1';
        $route=static function($path,$method,$callback) use ($ns) {
            register_rest_route($ns,'/sentinel'.$path,['methods'=>$method,'callback'=>$callback,'permission_callback'=>static fn($r)=>self::allowed() && (bool)wp_verify_nonce((string)$r->get_header('X-WP-Nonce'),'wp_rest')]);
        };
        $route('/status','GET',static fn()=>Jobs::status());
        $route('/scan','POST',static fn($r)=>Jobs::start($r['full']===true));
        $route('/scan/(?P<id>[a-fA-F0-9-]{36})/step','POST',static fn($r)=>Jobs::step($r['id']));
        $route('/scan/(?P<id>[a-fA-F0-9-]{36})/cancel','POST',static fn($r)=>Jobs::cancel($r['id']));
        $route('/references','GET',static function($r) {
            $snap=get_option(Jobs::SNAP,[]); $kind=$r['kind']??''; $search=$r['q']??''; $page=$r['page']??1;
            if (!is_string($kind)||!is_string($search)||!is_scalar($page)) return new \WP_Error('vps_invalid','Invalid search parameters.',['status'=>400]);
            if ($kind!==''&&!in_array($kind,self::KINDS,true)) return new \WP_Error('vps_invalid','Unsupported reference type.',['status'=>400]);
            if (!$snap) return ['rows'=>[],'total'=>0,'page'=>1,'per_page'=>50];
            return Store::list($snap['id'],$kind,substr(sanitize_text_field($search),0,160),min(800,max(1,(int)$page)));
        });
        $route('/fields','GET',static function() {
            $snap=get_option(Jobs::SNAP,[]); return $snap['acf']??['available'=>false,'fields'=>[],'limited'=>false];
        });
        $route('/acf-audit','GET',static fn()=>Jobs::acfAudit());
        $route('/runtime','GET',static fn()=>Telemetry::status());
        $route('/runtime/start','POST',static fn($r)=>Telemetry::start((array)$r->get_json_params()));
        $route('/runtime/stop','POST',static fn()=>Telemetry::stop());
        $route('/runtime/clear','POST',static fn()=>Telemetry::clear());
        $route('/runtime/(?P<id>[a-fA-F0-9-]{36})','GET',static fn($r)=>Telemetry::history($r['id']));
        $route('/regression','GET',static fn()=>Regression::status());
        $route('/regression/schedule','POST',static fn($r)=>Schedule::configure($r['interval']));
        $route('/regression/tests','POST',static fn($r)=>Regression::create((array)$r->get_json_params()));
        $route('/regression/tests/(?P<id>[a-fA-F0-9-]{36})','DELETE',static fn($r)=>Regression::remove($r['id']));
        $route('/regression/tests/(?P<id>[a-fA-F0-9-]{36})/visual','POST',static function($r) {
            if (strlen($r->get_body())>4096) return new \WP_Error('vps_visual','Report exceeds 4 KiB.',['status'=>413]);
            return Regression::importVisual($r->get_url_params()['id'],(array)$r->get_json_params());
        });
        $route('/regression/run','POST',static fn()=>Regression::start());
        $route('/regression/run/(?P<id>[a-fA-F0-9-]{36})/step','POST',static fn($r)=>Regression::step($r['id']));
        $route('/regression/run/(?P<id>[a-fA-F0-9-]{36})/cancel','POST',static fn($r)=>Regression::cancel($r['id']));
        foreach (['plan','run'] as $action) {
            $route('/changes/'.$action,'POST',static function($r)use($action) {
                if (strlen($r->get_body())>Changes::MAX_BYTES) return new \WP_Error('vps_changes','Report exceeds 256 KiB.',['status'=>413]);
                $report=$r->get_json_params();
                if (!is_array($report)) return new \WP_Error('vps_changes','Expected a Git report.',['status'=>400]);
                return $action==='run'?Regression::start($report):Changes::plan($report);
            });
        }
        $route('/regression/compare','GET',static function($r) {
            return Validation::compare(is_string($r['before'])?$r['before']:'',is_string($r['after'])?$r['after']:'');
        });
        $route('/validation','POST',static fn()=>Validation::start());
        $route('/validation/step','POST',static function($r) {
            $p=$r->get_json_params();
            if (!is_string($p['scan']??null) || (isset($p['run'])&&!is_string($p['run'])))
                return new \WP_Error('vps_validation','Invalid validation job.',['status'=>400]);
            return Validation::step($p['scan'],$p['run']??null);
        });
        $route('/report','GET',static fn()=>Report::export());
        $route('/release','GET',static fn()=>Regression::gate()+['review'=>Review::status()]);
        $route('/review','POST',static function($r) {
            if (strlen($r->get_body())>4096) return new \WP_Error('vps_review','Review exceeds 4 KiB.',['status'=>413]);
            return Review::change((array)$r->get_json_params());
        });
        $route('/diagnostics','GET',static fn()=>Diagnostics::report());
        $route('/diagnostics/explain','POST',static fn($r)=>Diagnostics::explain((array)$r->get_json_params()));
        $route('/manifest','GET',static fn()=>Manifest::export());
        $route('/manifest/compare','POST',static function($r) {
            if (strlen($r->get_body())>Manifest::MAX_BYTES+1000) return new \WP_Error('vps_manifest','Manifest exceeds upload limit.',['status'=>400]);
            $manifest=$r->get_json_params();
            if(!is_array($manifest))return new \WP_Error('vps_manifest','Expected a snapshot manifest object.',['status'=>400]);
            return Manifest::compare($manifest);
        });
        $route('/impact','POST',static function($r) {
            $kind=$r['kind']; $symbol=$r['symbol'];
            if (!is_string($kind)||!in_array($kind,self::KINDS,true)||!is_string($symbol)||!preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_.:\/-]{0,159}\z/D',$symbol))
                return new \WP_Error('vps_invalid','Enter a supported type and literal identifier.',['status'=>400]);
            return Jobs::impact($kind,$symbol);
        });
    }
    public static function render(): void {
        if (!self::allowed()) return;
        echo '<section class="vps-wrap"><div id="vps-app"><div class="vp-card" role="status"><h2>Sentinel</h2><p>Loading source intelligence…</p></div></div></section>';
    }
}
