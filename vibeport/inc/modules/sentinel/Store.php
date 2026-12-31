<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

final class Store {
    public static function table(): string { global $wpdb; return $wpdb->prefix.'vbp1_sentinel_refs'; }
    public const SCHEMA=3;
    public static function fileTable(): string { global $wpdb; return $wpdb->prefix.'vbp1_sentinel_files'; }
    public static function ensureSchema(): void {
        if ((int)get_option('vbp1_sentinel_schema',0)===self::SCHEMA) return;
        self::install();
        global $wpdb;
        foreach ([self::table(),self::fileTable()] as $table) {
            $column=$table===self::table()?'callback_name':'content_hash';
            $wpdb->get_var("SELECT $column FROM $table LIMIT 1");
            if ($wpdb->last_error) throw new \RuntimeException('Sentinel database index could not be created.');
        }
        update_option('vbp1_sentinel_schema',self::SCHEMA,false);
    }
    public static function install(): void {
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $table=self::table(); $charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            scan_id varchar(36) NOT NULL,
            kind varchar(30) NOT NULL,
            symbol varchar(160) NOT NULL DEFAULT '',
            symbol_hash char(64) NOT NULL,
            operation varchar(24) NOT NULL,
            api varchar(64) NOT NULL,
            file varchar(512) NOT NULL,
            file_hash char(64) NOT NULL,
            line int unsigned NOT NULL,
            confidence varchar(16) NOT NULL,
            callback_name varchar(160) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY scan_kind (scan_id,kind),
            KEY scan_symbol (scan_id,kind,symbol_hash),
            KEY scan_callback (scan_id,callback_name),
            KEY scan_file (scan_id,file_hash)
        ) $charset;");
        $files=self::fileTable();
        dbDelta("CREATE TABLE $files (
            scan_id varchar(36) NOT NULL,
            file_hash char(64) NOT NULL,
            file varchar(512) NOT NULL,
            content_hash char(64) NOT NULL,
            ref_count int unsigned NOT NULL,
            truncated tinyint unsigned NOT NULL,
            PRIMARY KEY  (scan_id,file_hash),
            KEY scan_content (scan_id,content_hash)
        ) $charset;");
    }
    public static function insert(string $id, array $refs): void {
        global $wpdb;
        foreach (array_chunk($refs, 100) as $chunk) {
            $placeholders=[]; $values=[];
            foreach ($chunk as $r) {
                $placeholders[]='(%s,%s,%s,%s,%s,%s,%s,%s,%d,%s,%s)';
                array_push($values,$id,$r['kind'],$r['symbol'],hash('sha256',$r['symbol']),$r['operation'],$r['api'],$r['file'],hash('sha256',$r['file']),$r['line'],$r['confidence'],$r['callback']??'');
            }
            $q='INSERT INTO '.self::table().' (scan_id,kind,symbol,symbol_hash,operation,api,file,file_hash,line,confidence,callback_name) VALUES '.implode(',',$placeholders);
            if ($wpdb->query($wpdb->prepare($q,$values)) === false) throw new \RuntimeException('Unable to write reference index.');
        }
    }
    public static function resetFile(string $id,string $label): void {
        global $wpdb;
        $where=['scan_id'=>$id,'file_hash'=>hash('sha256',$label)];
        foreach ([self::table(),self::fileTable()] as $table) {
            if ($wpdb->delete($table,$where,['%s','%s'])===false) throw new \RuntimeException('Index cleanup failed.');
        }
    }
    public static function recordFile(string $id,string $label,string $hash,int $count,bool $truncated): void {
        global $wpdb;
        if ($wpdb->insert(self::fileTable(),['scan_id'=>$id,'file_hash'=>hash('sha256',$label),'file'=>$label,'content_hash'=>$hash,'ref_count'=>$count,'truncated'=>(int)$truncated],['%s','%s','%s','%s','%d','%d'])===false) throw new \RuntimeException('File index write failed.');
    }
    public static function previousFile(string $id,string $label): ?array {
        global $wpdb;
        $r=$wpdb->get_row($wpdb->prepare('SELECT content_hash,ref_count,truncated FROM '.self::fileTable().' WHERE scan_id=%s AND file_hash=%s',$id,hash('sha256',$label)),ARRAY_A);
        if ($wpdb->last_error) throw new \RuntimeException('File index query failed.');
        return $r?:null;
    }
    public static function reuse(string $from,string $to,string $label,int $expected): void {
        global $wpdb; $table=self::table();
        $q="INSERT INTO $table (scan_id,kind,symbol,symbol_hash,operation,api,file,file_hash,line,confidence,callback_name) SELECT %s,kind,symbol,symbol_hash,operation,api,file,file_hash,line,confidence,callback_name FROM $table WHERE scan_id=%s AND file_hash=%s";
        $n=$wpdb->query($wpdb->prepare($q,$to,$from,hash('sha256',$label)));
        if ($n===false || $n!==$expected) throw new \RuntimeException('Cached index does not match its manifest.');
    }
    public static function missingFiles(string $old,string $new): int {
        global $wpdb; $t=self::fileTable();
        return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t a LEFT JOIN $t b ON a.file_hash=b.file_hash AND b.scan_id=%s WHERE a.scan_id=%s AND b.scan_id IS NULL",$new,$old));
    }
    public static function acfSelectors(string $id): array {
        global $wpdb; $table=self::table();
        // Hash grouping keeps case-sensitive selector identities.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT symbol_hash,MIN(symbol) AS symbol,COUNT(*) AS uses FROM $table WHERE scan_id=%s AND kind='acf' AND symbol<>'' GROUP BY symbol_hash ORDER BY uses DESC LIMIT 1501",$id),ARRAY_A);
        if ($wpdb->last_error) throw new \RuntimeException('ACF index query failed.');
        return $rows?:[];
    }
    public static function remove(string $id): void {
        global $wpdb; foreach ([self::table(),self::fileTable()] as $table) $wpdb->delete($table,['scan_id'=>$id],['%s']);
    }
    public static function purgeOthers(string $id): void {
        global $wpdb; foreach ([self::table(),self::fileTable()] as $table) $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE scan_id <> %s",$id));
    }
    public static function list(string $id,string $kind,string $search,int $page): array {
        global $wpdb;
        $where='scan_id = %s'; $args=[$id];
        if ($kind!=='') { $where.=' AND kind = %s'; $args[]=$kind; }
        if ($search!=='') { $where.=' AND (symbol LIKE %s OR file LIKE %s OR api LIKE %s)'; $like='%'.$wpdb->esc_like($search).'%'; array_push($args,$like,$like,$like); }
        $table=self::table();
        $count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE $where",$args));
        $query="SELECT kind,symbol,operation,api,file,line,confidence FROM $table WHERE $where ORDER BY id LIMIT %d OFFSET %d";
        $rows=$wpdb->get_results($wpdb->prepare($query,array_merge($args,[50,($page-1)*50])),ARRAY_A);
        return ['total'=>$count,'rows'=>$rows?:[],'page'=>$page,'per_page'=>50];
    }
    public static function matching(string $id,string $kind,array $symbols): array {
        global $wpdb;
        $table=self::table();
        $where='scan_id=%s AND kind=%s AND symbol_hash IN ('.implode(',',array_fill(0,count($symbols),'%s')).')';
        $args=array_merge([$id,$kind],array_map(static fn($s)=>hash('sha256',$s),$symbols));
        $total=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE $where",$args));
        $rows=$wpdb->get_results($wpdb->prepare("SELECT kind,symbol,operation,api,file,line,confidence FROM $table WHERE $where ORDER BY id LIMIT 300",$args),ARRAY_A);
        $unknown=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE scan_id=%s AND kind=%s AND confidence='unresolved'",$id,$kind));
        return ['refs'=>$rows?:[],'total'=>$total,'unknown'=>$unknown];
    }
}
