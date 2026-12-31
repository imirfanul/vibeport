<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Walk upstream from named functions through hook registrations and emitters. */
final class Graph {
    private const DEPTH=4, EDGES=60, ROOTS=20;

    private static function rows(string $sql,array $args): array {
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare($sql,$args),ARRAY_A);
        if ($wpdb->last_error) throw new \RuntimeException('Graph query failed.');
        return $rows?:[];
    }

    public static function upstream(array $snapshot,string $kind,array $symbols): array {
        $graph=['roots'=>[],'edges'=>[],'limited'=>false,'status'=>'ready'];
        if (($snapshot['parser']??'')!==Scanner::INDEX_VERSION) {
            $graph['status']='rescan';
            return $graph;
        }
        $id=$snapshot['id'];
        $table=Store::table();
        $symbols=array_values(array_unique($symbols));
        if (count($symbols)>100) {
            $symbols=array_slice($symbols,0,100);
            $graph['limited']=true;
        }
        try {
            $in=implode(',',array_fill(0,count($symbols),'%s'));
            $roots=self::rows("SELECT callback_name AS owner,file,line,api,operation FROM $table
                WHERE scan_id=%s AND kind=%s AND symbol_hash IN ($in)
                AND operation IN ('write','delete','emit') AND callback_name<>''
                ORDER BY id LIMIT %d",array_merge([$id,$kind],array_map(static fn($v)=>hash('sha256',$v),$symbols),[self::ROOTS+1]));
            if (count($roots)>self::ROOTS) $graph['limited']=true;
            $graph['roots']=array_slice($roots,0,self::ROOTS);
            $front=array_fill_keys(array_column($graph['roots'],'owner'),true);
            $visited=[];
            for ($depth=1;$front && $depth<=self::DEPTH;$depth++) {
                $visited+=$front;
                $in=implode(',',array_fill(0,count($front),'%s'));
                $remaining=self::EDGES-count($graph['edges']);
                $rows=self::rows("SELECT h.callback_name AS target,h.symbol AS hook,h.file AS registration,h.line AS registered_at,
                    e.callback_name AS caller,e.file AS emitter,e.line AS emitted_at
                    FROM $table h LEFT JOIN $table e ON e.scan_id=h.scan_id AND e.kind='hook'
                        AND e.operation='emit' AND e.symbol_hash=h.symbol_hash
                    WHERE h.scan_id=%s AND h.kind='hook' AND h.operation='subscribe'
                        AND h.symbol<>'' AND h.callback_name IN ($in)
                    ORDER BY h.id,e.id LIMIT %d",array_merge([$id],array_keys($front),[$remaining+1]));
                $front=[];
                if (count($rows)>$remaining) $graph['limited']=true;
                foreach (array_slice($rows,0,$remaining) as $edge) {
                    $caller=$edge['caller'];
                    $edge['depth']=$depth;
                    $edge['revisited']=$caller!==null && isset($visited[$caller]);
                    $graph['edges'][]=$edge;
                    if ($caller!==null && $caller!=='' && !$edge['revisited']) $front[$caller]=true;
                }
                if (count($graph['edges'])===self::EDGES) break;
            }
            if ($front) $graph['limited']=true;
            if ((get_option(Jobs::SNAP,[])['id']??null)!==$id) throw new \RuntimeException('Scan changed.');
        } catch (\Throwable $e) {
            return ['status'=>'unavailable','roots'=>[],'edges'=>[],'limited'=>true];
        }
        return $graph;
    }
}
