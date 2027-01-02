<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Portable, print-friendly report with fixed labels. No source paths or test inputs. */
final class Report {
    private const LABELS=[
        'post_status'=>'Post status','option_equals'=>'Site setting','post_meta_equals'=>'Post metadata',
        'woo_stock'=>'Stock status','woo_price'=>'Product price','http_status'=>'Page response',
        'http_contains'=>'Expected public text','http_absent'=>'Removed public text',
        'visual_compare'=>'Visual comparison','journey_cart'=>'Cart and checkout page',
        'journey_blocks'=>'WooCommerce Cart and Checkout blocks',
        'journey_variable'=>'WooCommerce variable product',
        'journey_wpforms'=>'WPForms submission',
        'journey_navigation'=>'Navigation and search',
        'journey_form'=>'Contact form validation and submission'
    ];
    public static function export() {
        ['gate'=>$gate,'run'=>$job]=Regression::gateWithRun();
        if (!$job || !Telemetry::environment())
            return new \WP_Error('vps_report','Complete a staging run before exporting.',['status'=>409]);
        $pass=$gate['status']==='evidence_passed';
        $label=$pass?'Evidence passed':'Release blocked';
        $color=$pass?'#087466':'#a33d20';
        $date=gmdate('d M Y · H:i', $job['finished']).' UTC';
        $counts=['pass'=>0,'fail'=>0,'inconclusive'=>0];
        $rows='';
        foreach ($job['results'] as $i=>$r) {
            $outcome=isset($counts[$r['status']])?$r['status']:'inconclusive';
            $counts[$outcome]++;
            $rows.='<tr><td>'.($i+1).'</td><td>'.(self::LABELS[$r['type']]??'Check').'</td><td>'.ucfirst($outcome).'</td></tr>';
        }
        $notes='';
        foreach (array_unique(array_merge($gate['reasons'],$gate['warnings'])) as $note)
            $notes.='<li>'.esc_html($note).'</li>';
        $html=<<<HTML
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Staging QA report</title><style>
body{margin:auto;padding:5%;max-width:760px;font:16px/1.5 system-ui,sans-serif;color:#183448}
header{border-top:5px solid $color;padding:18px 0;color:$color;font-weight:700}
h1{font-size:32px;margin:0}h2{font-size:21px;margin-top:30px}
table{border-collapse:collapse;width:100%}td,th{padding:9px 4px;text-align:left;border-bottom:1px solid #ccd9dd}
tr{break-inside:avoid}footer{margin-top:32px;color:#4d6370;font-size:14px}
</style><header>VIBEPORT &nbsp; / &nbsp; STAGING QA</header>
<h1>$label</h1><p>Latest completed run · $date</p>
<p><b>{$counts['pass']} passed</b> &nbsp; {$counts['fail']} failed &nbsp; {$counts['inconclusive']} inconclusive</p>
<h2>Checks performed</h2><table><thead><tr><th>#</th><th>Check</th><th>Result</th></tr></thead><tbody>$rows</tbody></table>
<h2>Release notes</h2><ul>$notes</ul><footer>Results reflect the recorded run. Test names and customer data are omitted. Browser checks use imported measurements. Checkout checks stop before placing an order. This report does not authorize deployment.</footer></html>
HTML;
        return ['html'=>$html];
    }
}
