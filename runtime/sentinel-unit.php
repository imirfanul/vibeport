<?php
define('VPS_TESTING',true);
require __DIR__.'/../vibeport/inc/modules/sentinel/Scanner.php';
require __DIR__.'/../vibeport/inc/modules/sentinel/Impact.php';
use VibePort\Sentinel\Scanner;
use VibePort\Sentinel\Impact;
$count=0;
function check($condition,$message) {global $count; if (!$condition) throw new RuntimeException($message); $count++; echo "PASS $message\n";}
$source= <<<'FIXTURE'
<?php
// get_field('commented');
function get_field($x) {}
class Example { public function get_field($x) {} }
$obj->get_field('method');
Example::get_field('static');
get_field('office_hours');
update_field('field_hours', $new);
get_field($name);
get_field('office_' . 'hours');
get_post_meta(get_the_ID(), 'doctor');
update_option("office_hours", $data);
add_action('acf/save_post', 'callback');
do_action('acf/save_post');
register_post_type('doctors', []);
get_fields();
\get_field('office_hours');
get_field('Office Hours');
get_field(selector: 'office_hours');
get_post_meta($post, ['array']);
FIXTURE;
$r=Scanner::extract($source,'themes/mock/functions.php');
$refs=$r['references'];
check(count($refs)===14,'skip comments, method declarations and method/static calls');
check($refs[0]['symbol']==='office_hours' && $refs[0]['line']===7,'literal field and accurate line evidence');
check($refs[1]['operation']==='write','ACF write operation');
check($refs[2]['confidence']==='unresolved'&&$refs[3]['confidence']==='unresolved','dynamic and concatenated arguments unresolved');
check($refs[4]['kind']==='post-meta'&&$refs[4]['symbol']==='doctor','nested first argument and second selector');
check($refs[5]['kind']==='option','option reference');
check($refs[6]['symbol']==='acf/save_post'&&$refs[7]['operation']==='emit','hook subscription and emission');
check($refs[8]['kind']==='post-type','post type registration');
check($refs[9]['confidence']==='unresolved','get_fields all/dynamic');
check($refs[10]['symbol']==='office_hours'&&$refs[10]['confidence']==='literal','fully qualified global call');
check($refs[11]['confidence']==='unresolved'&&$refs[12]['confidence']==='unresolved'&&$refs[13]['confidence']==='unresolved','non-identifier, named arg, array unresolved');
$ns=Scanner::extract('<?php namespace Test; get_field("hours"); \get_field("hours"); Other\get_field("hours");','file.php')['references'];
check(count($ns)===2 && $ns[0]['confidence']==='inferred' && $ns[1]['confidence']==='literal','namespace conservatism');
check(Scanner::extract($source,'x.php',1)['truncated']===true,'per-file reference budget');
$report=Impact::evaluate([$refs[0],$refs[1]],2,2,[],false);
check($report['risk']==='High'&&$report['total']===2&&$report['files_shown']===1,'impact evidence and write risk');
check(Impact::evaluate([],0,0,[],true)['risk']==='Unknown','no false safe verdict');
check(Impact::evaluate([$refs[0]],301,0,[],true)['risk']==='High','paginated evidence rated conservatively');
require __DIR__.'/../vibeport/inc/modules/sentinel/AcfAudit.php';
$audit=VibePort\Sentinel\AcfAudit::evaluate(['available'=>true,'fields'=>[
 ['key'=>'field_a','name'=>'hours','type'=>'text','group'=>'Group A','parent'=>''],
 ['key'=>'field_b','name'=>'hours','type'=>'number','group'=>'Group B','parent'=>''],
],'local_json'=>['fields'=>[
 ['key'=>'field_a','name'=>'hours','type'=>'number','group'=>'Group A','parent'=>'','file'=>'themes/mock/acf-json/group.json'],
],'files'=>1,'skipped'=>0,'limited'=>false]], [['symbol'=>'unmapped','uses'=>2],['symbol'=>'hours','uses'=>4]]);
$types=array_column($audit['findings'],'type');
check(in_array('ambiguous_name',$types,true),'ACF ambiguous field names flagged');
check(in_array('definition_difference',$types,true),'ACF JSON active type difference flagged');
check(in_array('unmapped_selector',$types,true),'unmapped selector a review candidate');
check($audit['active_fields']===2&&$audit['json_fields']===1,'ACF counts');
echo "TOTAL $count tests passed\n";
