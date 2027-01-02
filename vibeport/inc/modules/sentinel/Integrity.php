<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Read-only comparison. Archive entries are never extracted or executed. */
final class Integrity {
    private const MAX_FILES=5000, MAX_BYTES=268435456;
    public static function compare(string $path,string $slug,bool $approved=false): array {
        if (!class_exists('ZipArchive')) throw new \RuntimeException('Enable PHP zip.');
        if (!preg_match('/\A[a-zA-Z0-9_-]+\z/',$slug) || !stream_is_local($path) || !is_file($path) ||
            !is_readable($path) || filesize($path)>67108864) throw new \RuntimeException('Use a plugin folder name and local ZIP up to 64 MiB.');
        $root=WP_PLUGIN_DIR.'/'.$slug;
        if (!is_dir($root) || is_link($root)) throw new \RuntimeException('Choose an installed plugin folder without symlinks.');
        $digest=hash_file('sha256',$path);
        $review=$approved?Review::status():[];
        if ($approved && (($review['status']??'')!=='approved' || ($review['evidence']['artifact']??'')!==$digest))
            throw new \RuntimeException('A current approval for this ZIP is required.');
        $zip=new \ZipArchive();
        if ($zip->open($path,\ZipArchive::RDONLY)!==true) throw new \RuntimeException('Cannot read ZIP.');
        $expected=[]; $seen=[]; $total=0;
        try {
            if ($zip->numFiles>self::MAX_FILES) throw new \RuntimeException('Too many archive entries.');
            for ($i=0;$i<$zip->numFiles;$i++) {
                $entry=$zip->statIndex($i);
                $name=$entry['name']??'';
                $key=strtolower(rtrim($name,'/'));
                if (!str_starts_with($name,$slug.'/') || isset($seen[$key]) || str_contains($name,'\\') ||
                    array_intersect(explode('/',rtrim($name,'/')),['','.','..']) || preg_match('/[\x00-\x1f\x7f]/',$name))
                    throw new \RuntimeException('Unexpected ZIP layout. Use one matching plugin directory.');
                $seen[$key]=true;
                if ($zip->getExternalAttributesIndex($i,$os,$attr) && (($attr>>16)&0170000)===0120000)
                    throw new \RuntimeException('Archive symlinks are unsupported.');
                if (str_ends_with($name,'/')) continue;
                $total+=$entry['size'];
                if ($total>self::MAX_BYTES) throw new \RuntimeException('Archive exceeds the uncompressed limit.');
                $stream=$zip->getStream($name);
                if (!$stream) throw new \RuntimeException('Unreadable ZIP member.');
                $ctx=hash_init('sha256');
                try { $count=hash_update_stream($ctx,$stream,$entry['size']+1); }
                finally { fclose($stream); }
                if ($count!==$entry['size']) throw new \RuntimeException('Incomplete ZIP member.');
                $expected[substr($name,strlen($slug)+1)]=hash_final($ctx);
            }
        } finally { $zip->close(); }
        if (!$expected || hash_file('sha256',$path)!==$digest) throw new \RuntimeException('Empty or changed archive.');
        $installed=self::installed($root,$expected);
        // Detect changes to earlier files, replacements and additions during the first walk.
        if ($installed!==self::installed($root,$expected) || hash_file('sha256',$path)!==$digest)
            throw new \RuntimeException('Files changed during verification. Pause updates and retry.');
        $changed=[]; $extra=[]; $matched=0;
        foreach ($installed as $relative=>$hash) {
            if (!isset($expected[$relative])) { $extra[]=$relative; continue; }
            if ($hash!==$expected[$relative]) $changed[]=$relative;
            else $matched++;
            unset($expected[$relative]);
        }
        if ($approved && (Review::status()['revision']!==$review['revision'] || $review['expires']<=time()))
            throw new \RuntimeException('Approval changed during verification.');
        return ['status'=>($changed||$extra||$expected)?'different':'match','sha256'=>$digest,'approval_checked'=>$approved,
            'matched'=>$matched,'changed'=>$changed,'missing'=>array_keys($expected),'extra'=>$extra];
    }

    private static function installed(string $root,array $expected): array {
        clearstatcache(true);
        if (is_link($root) || !is_dir($root)) throw new \RuntimeException('Plugin folder changed.');
        $installed=[]; $total=0;
        $files=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (count($installed)>=self::MAX_FILES || $file->isLink() || !$file->isFile())
                throw new \RuntimeException('Unexpected filesystem entry or file limit reached.');
            $relative=str_replace(DIRECTORY_SEPARATOR,'/',substr($file->getPathname(),strlen($root)+1));
            // Extra paths already disqualify a match. Avoid reading their contents.
            if (!isset($expected[$relative])) { $installed[$relative]=null; continue; }
            $total+=$file->getSize();
            if ($total>self::MAX_BYTES) throw new \RuntimeException('Installed files exceed the verification limit.');
            $hash=hash_file('sha256',$file->getPathname());
            if ($hash===false) throw new \RuntimeException('Unable to read installed file.');
            $installed[$relative]=$hash;
        }
        ksort($installed,SORT_STRING);
        return $installed;
    }
}
