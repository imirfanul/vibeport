#!/usr/bin/env python3
"""Create a disposable WordPress staging copy on loopback using WP-CLI and a fresh destination."""
import argparse, os, pathlib, secrets, shutil, sqlite3, subprocess, tempfile, json
from urllib.parse import urlsplit
Path=pathlib.Path
p=argparse.ArgumentParser(description=__doc__)
p.add_argument('source',type=Path)
p.add_argument('destination',type=Path)
p.add_argument('--url',default='http://127.0.0.1:8188')
p.add_argument('--wp',default='wp',help='WP-CLI executable or wrapper')
p.add_argument('--mysql-config',type=Path,help='Separate WordPress configuration pointing at an EMPTY staging database for MySQL')
a=p.parse_args()
src=a.source.resolve(strict=True);target=a.destination.resolve()
url=urlsplit(a.url)
if not (url.scheme=='http' and url.hostname in ('127.0.0.1','localhost') and url.port and not url.username and not url.password and not url.path and not url.query and not url.fragment):
    raise SystemExit('Use http://127.0.0.1:PORT for a private staging site')
if target==src or src in target.parents or target in src.parents or target.exists() or a.destination.is_symlink() or not (src/'wp-load.php').is_file():
    raise SystemExit('Choose an existing single-site WordPress root and an unused destination outside that root')
os.umask(0o077)
def cli(folder,*args,quiet=True):
    try:return subprocess.run([a.wp,'--path='+str(folder),'--skip-plugins','--skip-themes','--no-color',*args],check=True,capture_output=quiet,text=True).stdout.strip()
    except subprocess.CalledProcessError as err:
        raise SystemExit('WP-CLI step failed: '+str(err.stderr or 'check configuration')[-350:]) from None
metadata=cli(src,'eval',"""global $wpdb;echo wp_json_encode(['url'=>get_option('siteurl'),'home'=>get_option('home'),'prefix'=>$wpdb->prefix,'sqlite'=>defined('FQDB')?FQDB:'','multi'=>is_multisite()]);""")
m=json.loads(metadata)
if m['multi'] or not m['prefix'].replace('_','a').isalnum() or not m['url'].startswith(('https://','http://')):
    raise SystemExit('Use one standard WordPress site at a time')
if not m['sqlite'] and not a.mysql_config:
    raise SystemExit('This installation needs --mysql-config for an empty, dedicated staging database')
exclusions={'wp-config.php','wp-config-local.php','db.php','object-cache.php','advanced-cache.php','sunrise.php','database','cache','backups','updraft','debug.log','error_log','node_modules','wp-cli.yml','wp-cli.local.yml','wp-cli.phar','php.ini','mu-plugins'}
def ignore(root,items):
    return [name for name in items if (name in exclusions and Path(root) in (src,src/'wp-content')) or name.startswith('.') or name.endswith(('.sql','.sql.gz','.log','.pem','.key','.bak')) or (Path(root)/name).is_symlink()]
print('Copying WordPress, plugins, themes and uploads to a new private folder')
shutil.copytree(src,target,ignore=ignore);target.chmod(0o700)
if m['sqlite']:
    db=target/'wp-content'/'database'
    db.mkdir(mode=0o700,exist_ok=True)
    if not (src/'wp-content/db.php').is_file():raise SystemExit('SQLite database drop-in missing')
    drop=target/'wp-content/plugins/sqlite-database-integration/db.copy'
    if not drop.exists():raise SystemExit('Use the official SQLite Database Integration drop-in')
    shutil.copy2(drop,target/'wp-content/db.php')
    con=sqlite3.connect(Path(m['sqlite']).resolve().as_uri()+'?mode=ro',uri=True);dest=sqlite3.connect(db/'local.sqlite')
    try:con.backup(dest)
    finally:con.close();dest.close()
    config="""<?php
define('DB_NAME','local');
define('DB_USER','');
define('DB_PASSWORD','');
define('DB_HOST','localhost');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('DB_PATH',__DIR__.'/wp-content/database/local.sqlite');
$table_prefix='"""+m['prefix']+"';\n"
    for k in ('AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT'):
        config+="define('"+k+"','"+secrets.token_hex(40)+"');\n"
    config+="if(!defined('ABSPATH')) define('ABSPATH',__DIR__.'/');\nrequire_once ABSPATH.'wp-settings.php';\n"
else:
    config=a.mysql_config.read_text()
    if 'wp-settings.php' not in config or '<?php' not in config:raise SystemExit('Supply a full, separate staging wp-config.php')
prelude="""
define('WP_HTTP_BLOCK_EXTERNAL',true);
define('DISABLE_WP_CRON',true);
define('AUTOMATIC_UPDATER_DISABLED',true);
define('WP_ENVIRONMENT_TYPE','local');
define('WP_DEBUG',false);
"""
(target/'wp-config.php').write_text(config.replace('<?php','<?php\n'+prelude,1))
mu=target/'wp-content/mu-plugins';mu.mkdir(exist_ok=True)
(mu/'vp-local-guard.php').write_text("""<?php
defined('ABSPATH') || exit;
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
add_filter('pre_http_request',static function(){return new WP_Error('staging_offline','External calls are disabled on this copy.');},PHP_INT_MAX);
add_filter('pre_option_blog_public','__return_zero');
""")
if not m['sqlite']:
    if cli(target,'db','query','SHOW TABLES','--skip-column-names'):raise SystemExit('The destination database is not empty. Nothing was imported.')
    with tempfile.TemporaryDirectory() as temp:
        dump=str(Path(temp)/'transfer.sql')
        cli(src,'db','export',dump,'--single-transaction','--skip-lock-tables','--tables='+cli(src,'db','tables','--all-tables-with-prefix','--format=csv'))
        cli(target,'db','import',dump)
for before in sorted(set([m['home'],m['url']]),key=len,reverse=True):
    if before and before!=a.url:cli(target,'search-replace',before,a.url,'--all-tables-with-prefix','--skip-columns=guid','--precise','--quiet')
cli(target,'option','update','siteurl',a.url)
cli(target,'option','update','home',a.url)
cli(target,'eval',"""global $wpdb;
foreach($wpdb->get_col("SELECT option_name FROM {$wpdb->options}") as $key){
 if(str_starts_with($key,'vbp1_')||str_starts_with($key,'_transient_')||str_starts_with($key,'_site_transient_'))delete_option($key);
}
delete_metadata('user',0,'session_tokens','',true);delete_metadata('user',0,'_application_passwords','',true);
update_option('blog_public','0');
""")
if cli(target,'option','get','siteurl')!=a.url:raise SystemExit('URL verification failed')
print('Local copy verified. Serve only on loopback, behind the supplied router. Keep staging data private.')
