<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Offline, one-way evidence transfer. Never contacts another site or deploys code. */
final class Review {
    private const KEY='vbp1_sentinel_signer', STATE='vbp1_sentinel_review';
    private const PREFIX='vibeport-staging-v2.';
    private const TTL=3600;

    private static function error(string $msg,int $status=409): \WP_Error {
        return new \WP_Error('vps_review',$msg,['status'=>$status]);
    }

    private static function available(): bool {
        return extension_loaded('sodium') && function_exists('sodium_crypto_sign_seed_keypair')
            && function_exists('sodium_crypto_sign_publickey') && function_exists('sodium_crypto_sign_secretkey')
            && function_exists('sodium_crypto_sign_detached') && function_exists('sodium_crypto_sign_verify_detached');
    }

    private static function pair(string $seed): string {
        // A database copy alone does not carry a usable signing key to another site.
        // Keep existing 0.8 signer identities while changing the signed report format.
        $material=hash_hmac('sha256','vibeport-staging-v1.'.home_url().'.'.$seed,wp_salt('auth'),true);
        return sodium_crypto_sign_seed_keypair($material);
    }

    private static function read(): array {
        $state=get_option(self::STATE,[]);
        if (($state['site']??'')!==hash('sha256',home_url())) return ['revision'=>'','history'=>[]];
        // A legacy approval has no ZIP digest. Keep the trust pin and history only.
        if (($state['format']??null)!==2 && !empty($state['key'])) {
            $state=['revision'=>$state['revision'],'history'=>$state['history'],'status'=>'paired','key'=>$state['key']];
        }
        if (self::teamRequired() && $state['status']==='approved' && empty($state['team'])) {
            $state['status']='expired';
        }
        if (($state['expires']??0)<=time() && in_array($state['status'],['waiting','pending','approved'],true)) {
            $state['status']='expired';
        }
        return $state;
    }

    private static function teamRequired(): bool {
        return defined('VIBEPORT_REQUIRE_SECOND_ADMIN') && VIBEPORT_REQUIRE_SECOND_ADMIN;
    }

    public static function status(): array {
        $mode=wp_get_environment_type();
        $view=['mode'=>$mode,'available'=>self::available(),'paused'=>(bool)\VibePort\config()['paused']];
        if ($mode==='production') {
            $state=self::read();
            unset($state['site']);
            $view['team_required']=self::teamRequired();
            $view['independent']=self::teamRequired() || !empty($state['team']);
            $view['can_approve']=!$view['independent'] || !in_array(get_current_user_id(),
                [$state['requester']??0,$state['importer']??0],true);
            return $view+$state;
        }
        if ($mode==='staging' && $view['available']) {
            $seed=get_option(self::KEY,'');
            $view['key']=$seed?bin2hex(sodium_crypto_sign_publickey(self::pair($seed))):'';
        }
        return $view;
    }

    public static function change(array $p) {
        $op=$p['action']??'';
        $restricted=!Admin::allowed();
        if ($restricted && (!Reviewer::allowed() || !in_array($op,['approve','reject'],true)))
            return self::error('Administrator access required.',403);
        if (!is_string($op) || ($p['confirm']??false)!==true) return self::error('Confirm this review action.',400);
        return StateLock::run('release_review',static function()use($p,$op,$restricted){
            $view=self::status();
            if (!in_array($op,['unpair','revoke','reject'],true)) {
                if ($view['paused']) return self::error('Resume VibePort first.',423);
                if (!$view['available']) return self::error('Enable native PHP sodium for signed reviews.',503);
            }
            if ($view['mode']==='staging' && $view['available']) {
                if ($op==='generate' && ($p['key']??null)===$view['key']) {
                    if (!update_option(self::KEY,bin2hex(random_bytes(32)),false)) return self::error('Could not create the signing identity.');
                    return self::status();
                }
                if ($op==='sign' && $view['key'] && ($p['key']??null)===$view['key']) return self::sign($p);
            }
            if ($view['mode']!=='production') return self::error('This action is unavailable on this environment.',403);
            $s=self::read();
            if ($restricted && ($s['status']??'')!=='pending') return self::error('No pending review.');
            if (($p['revision']??null)!==$s['revision']) return self::error('The review changed. Refresh before continuing.');
            return self::transition($s,$p,$op);
        });
    }

    private static function hex($value): bool {
        return is_string($value) && preg_match('/\A[0-9a-f]{64}\z/',$value)===1;
    }

    private static function sign(array $p) {
        if (!self::hex($p['challenge']??null)) return self::error('Paste the production review code.',400);
        $gate=Regression::gate();
        $snap=get_option(Jobs::SNAP,[]);
        $last=get_option(Regression::HISTORY,[])[0]??[];
        $scan=get_option(Jobs::JOB,[]);
        $run=get_option(Regression::JOB,[]);
        if ($gate['status']!=='evidence_passed' || $gate['run_id']!==($p['run']??null) ||
            $snap['id']!==$gate['scan_id'] || $last['id']!==$gate['run_id'] ||
            ($scan['id']??'')!==$snap['id'] || ($scan['status']??'')!=='complete' ||
            ($run['id']??'')!==$last['id'] || ($run['status']??'')!=='complete')
            return self::error('Run validation and refresh the passing evidence before signing.');
        if (!self::hex($p['artifact']??null)) return self::error('Select a release ZIP to sign.',400);
        $expires=min(min(strtotime($snap['finished']),$last['finished'])+self::TTL,$gate['visual_expires']??PHP_INT_MAX);
        if ($expires<=time()) return self::error('Evidence expired. Validate again.');
        $payload=['challenge'=>$p['challenge'],'scan'=>$snap['id'],'run'=>$last['id'],'tests'=>$gate['tests'],
            'issued'=>time(),'expires'=>$expires,'limited'=>!empty($snap['limited'])||!empty($snap['skips']),
            'git'=>$last['git_head']??null,'git_warnings'=>count($last['git_warnings']??[]),
            'artifact'=>$p['artifact'],'visual_tests'=>$gate['visual_tests']];
        $message=self::PREFIX.base64_encode(wp_json_encode($payload));
        $key=sodium_crypto_sign_secretkey(self::pair(get_option(self::KEY)));
        return ['report'=>$message.'.'.base64_encode(sodium_crypto_sign_detached($message,$key))];
    }

    private static function verify(array $s,$report) {
        $bad=self::error('Invalid or expired report. Check the staging key and current review code.',400);
        if (!is_string($report) || strlen($report)>2048 || !str_starts_with($report,self::PREFIX)) return $bad;
        $parts=explode('.',$report);
        if (count($parts)!==3) return $bad;
        $sig=base64_decode($parts[2],true);
        if ($sig===false || strlen($sig)!==SODIUM_CRYPTO_SIGN_BYTES ||
            !sodium_crypto_sign_verify_detached($sig,self::PREFIX.$parts[1],hex2bin($s['key']))) return $bad;
        $body=base64_decode($parts[1],true);
        $data=$body===false?null:json_decode($body,true,4);
        // Strict allowlist even for a trusted staging signer.
        if (!is_array($data) || array_keys($data)!==['challenge','scan','run','tests','issued','expires','limited','git','git_warnings','artifact','visual_tests'] ||
            !self::hex($data['artifact']) || !is_int($data['visual_tests']) || $data['visual_tests']<0 ||
            !is_int($data['tests']) || $data['tests']<1 || $data['tests']>Regression::MAX_TESTS ||
            $data['visual_tests']>$data['tests'] ||
            $data['challenge']!==$s['challenge'] || !is_string($data['scan']) || !wp_is_uuid($data['scan'],4) ||
            !is_string($data['run']) || !wp_is_uuid($data['run'],4) ||
            !is_bool($data['limited']) || !is_int($data['git_warnings']) || $data['git_warnings']<0 ||
            ($data['git']!==null && (!is_string($data['git']) || !preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/',$data['git']))) ||
            !is_int($data['issued']) || !is_int($data['expires']) || $data['issued']>time()+60 ||
            $data['issued']<$s['created']-60 || $data['expires']<=time() ||
            $data['expires']<=$data['issued'] || $data['expires']>$data['issued']+self::TTL) return $bad;
        unset($data['challenge']);
        return $data;
    }

    private static function transition(array $s,array $p,string $op) {
        $status=$s['status']??'unpaired';
        if ($op==='pair' && $status==='unpaired' && self::hex($p['key']??null)) {
            $s['key']=$p['key'];
            $s['status']='paired';
        } elseif ($op==='request' && in_array($status,['paired','expired','revoked','rejected'],true)) {
            if (!is_bool($p['team']??false)) return self::error('Invalid review policy.',400);
            unset($s['evidence'],$s['importer'],$s['approver']);
            $s['team']=self::teamRequired() || !empty($p['team']);
            $s['requester']=get_current_user_id();
            $s['status']='waiting';
            $s['challenge']=bin2hex(random_bytes(32));
            $s['created']=time();
            $s['expires']=$s['created']+self::TTL;
        } elseif ($op==='import' && $status==='waiting') {
            $data=self::verify($s,$p['report']??null);
            if (is_wp_error($data)) return $data;
            if (($p['artifact']??null)!==$data['artifact']) return self::error('The ZIP differs from the signed file. Check the release package.');
            $s['team']=$s['team'] || self::teamRequired();
            $s['importer']=get_current_user_id();
            $s['evidence']=$data;
            $s['expires']=min($s['expires'],$data['expires']);
            $s['status']='pending';
            unset($s['challenge']);
        } elseif ($op==='approve' && $status==='pending' && $s['expires']>time()) {
            if (!self::hex($p['artifact']??null) || $p['artifact']!==($s['evidence']['artifact']??null))
                return self::error('Select the same release ZIP again before approval.');
            $actor=get_current_user_id();
            if ((self::teamRequired() || $s['team']) && in_array($actor,[$s['requester'],$s['importer']],true))
                return self::error('Another authorized reviewer must approve this review.',403);
            $s['team']=$s['team'] || self::teamRequired();
            $s['approver']=$actor;
            $s['status']='approved';
        } elseif ($op==='reject' && in_array($status,['waiting','pending'],true)) {
            unset($s['challenge']);
            $s['status']='rejected';
        } elseif ($op==='revoke' && $status==='approved') {
            $s['status']='revoked';
        } elseif ($op==='unpair' && $status!=='unpaired') {
            $s=['status'=>'unpaired','history'=>$s['history']];
        } else return self::error('Check the key, environment and latest review state.');
        $s['format']=2;
        $s['site']=hash('sha256',home_url());
        $s['revision']=wp_generate_uuid4();
        array_unshift($s['history'],['at'=>time(),'actor'=>get_current_user_id(),'action'=>$op,
            'run'=>$s['evidence']['run']??null,'artifact'=>$s['evidence']['artifact']??null,
            'team'=>$s['team']??false,'key'=>substr($s['key']??'',0,12)]);
        $s['history']=array_slice($s['history'],0,20);
        StateLock::put(self::STATE,$s);
        return self::status();
    }
}
