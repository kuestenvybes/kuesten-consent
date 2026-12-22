#!/usr/bin/env bash
set -eu
KVC_SRC=$(cd "$(dirname "$0")/.." && pwd -P)
export KVC_SRC
cd "$(mktemp -d)"
mkdir wp-content
php <<'PHP'
<?php
namespace Kueste\Consent;
define('ABSPATH',getcwd().'/');
define('WP_CONTENT_DIR',getcwd().'/wp-content');
function get_option($key,$default=false) {return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value,$autoload=false) {$GLOBALS['opts'][$key]=$value;}
function delete_option($key) {unset($GLOBALS['opts'][$key]);}
function wp_is_file_mod_allowed($type) {return true;}
function is_multisite() {return false;}
function background_mode() {return 'handles';}
function guard_preferences() {return ['enabled'=>true];}
function check_rule($ok,$msg) {if (!$ok) throw new \RuntimeException($msg);}
require getenv('KVC_SRC').'/start-rules.php';
$dirs=launch_folders();
$files=launch_files();
check_rule($dirs['web']===getcwd().'/kvc-scripts' && $dirs['scheduled']===getcwd().'/kvc-cron','dedicated roots');
mkdir('scripts');
file_put_contents('scripts/run.php','<?php exit;');
mkdir('cronjobs');
file_put_contents('cronjobs/.user.ini','max_execution_time=15');
mkdir('elsewhere');
symlink(getcwd().'/elsewhere','cron');
file_put_contents('.user.ini',"auto_prepend_file = '/other.php'\n");
launch_sync();
check_rule(!file_exists($dirs['scheduled'].'/.user.ini'),'inherited setting');
unlink('.user.ini');
launch_sync();
check_rule(!file_exists('scripts/.user.ini'),'opt in');
foreach (['web','scheduled'] as $key) {
    foreach ($files as $name=>$body) check_rule(launch_owned($dirs[$key].'/'.$name,$body),'provision');
}
$ini=$dirs['scheduled'].'/.user.ini';
$inode=fileinode($ini);
launch_sync();
check_rule(fileinode($ini)===$inode,'no rewrite');
unlink($ini);
update_option('kvc_launch_extra',['cron','cronjobs','scripts','../elsewhere']);
launch_sync();
check_rule(launch_owned($ini,$files['.user.ini']),'missing rule restored');
check_rule(!file_exists('elsewhere/.user.ini'),'symlink');
check_rule(launch_owned('scripts/.user.ini',$files['.user.ini']),'optional directory');
check_rule(file_get_contents('cronjobs/.user.ini')==='max_execution_time=15','foreign file');
file_put_contents($dirs['web'].'/original.php','<?php exit;');
update_option('kvc_launch_off',1);
launch_sync();
check_rule(!file_exists($ini) && !file_exists('scripts/.user.ini'),'disabled');
update_option('kvc_launch_off',0);
launch_sync();
check_rule(launch_owned($dirs['web'].'/.user.ini',$files['.user.ini']),'reactivate');
file_put_contents($ini,'; modified');
launch_remove();
check_rule(file_get_contents($ini)==='; modified','modified');
check_rule(file_exists($dirs['web'].'/original.php') && !file_exists($dirs['web'].'/.user.ini'),'safe cleanup');
echo "Start rules, repair, opt-in, conflicts, symlinks, cleanup OK\n";
PHP
