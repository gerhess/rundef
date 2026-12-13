#!/usr/bin/env python3
"""Run RunDef regression tests in a disposable copy and restricted MySQL database."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time


SUITES = (
    'runtime_test', 'agent_api_test', 'assistant_update_definition_test',
    'application_deletion_test',
    'definition_snapshot_test',
    'release_runtime_test',
    'release_http_test',
    'release_concurrency_test',
    'authorization_test',
    'durable_process_test',
    'native_algorithm_test',
    'math_paper_test',
    'durable_write_test',
    'durable_control_test',
    'durable_effect_test',
    'durable_http_test',
    'inference_runtime_test',
    'agent_runtime_test',
    'codex_runtime_test',
    'application_build_test',
    'build_security_test',
    'mcp_discovery_test',
    'mcp_tool_test',
    'mcp_artifact_test',
    'vault_key_rotation_test',
    'improvement_test',
    'skill_test',
    'tenant_isolation_test',
    'runtime_benchmark_test',
    'experiment_test',
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', default='/usr/bin/php8.2', help='PHP CLI binary, version 8.1+')
    parser.add_argument('--suite', action='append', choices=SUITES, help='Run only selected suites; repeatable')
    parser.add_argument('--live-build', action='store_true', help='Opt-in: real Codex consumption, approved purchases acceptance case, no publication')
    parser.add_argument('--live-native-algorithm', action='store_true', help='Opt-in: one bounded real Codex metadata-generation acceptance for native WHILE, no publication')
    parser.add_argument('--live-math-paper', action='store_true', help='Opt-in: one observed Codex derivation, RunDef verification and disposable PDF evidence')
    parser.add_argument('--live-research', action='store_true', help='Opt-in: one real Codex call, sandbox experiment, independent verification and browser acceptance')
    parser.add_argument('--live-improvement', action='store_true', help='Opt-in: real Codex correction of the approved disposable purchases case')
    parser.add_argument('--research-replay', help='Replay a saved candidate.py in the research process without model calls')
    parser.add_argument('--browser-replay', help='Replay browser acceptance from a saved build.json, without model calls')
    parser.add_argument('--browser-suite', choices=['mcp_artifact_test','improvement_test','experiment_test'], help='Run fixture-only browser acceptance; no real model/server')
    parser.add_argument('--browser-module', help='Absolute path to a host-installed Playwright module (live acceptance only)')
    parser.add_argument('--chromium', help='Absolute path to a host-installed Chromium binary (live acceptance only)')
    options = parser.parse_args()
    if sum(map(bool,[options.live_build,options.live_improvement,options.live_research,options.live_native_algorithm,options.live_math_paper]))>1:
        parser.error('Choose --live-build or --live-improvement')
    options.live_build = options.live_build or options.live_improvement or options.live_research
    service_mode = options.live_build or options.live_native_algorithm or options.live_math_paper or bool(options.research_replay)
    browser_mode = options.live_build or bool(options.browser_replay) or bool(options.browser_suite) or bool(options.research_replay)
    if browser_mode and (options.suite or not options.browser_module or not options.chromium or sum(map(bool,[options.live_build,options.browser_replay,options.browser_suite,options.research_replay]))!=1):
        parser.error('Choose one browser mode with --browser-module and --chromium, without --suite')
    if not browser_mode and (options.browser_module or options.chromium):
        parser.error('Browser options require --live-build, --browser-replay or --browser-suite')
    php = shutil.which(options.php)
    if not php:
        parser.error('PHP CLI binary not found')
    probe = subprocess.run(
        [php, '-r', 'echo json_encode([PHP_VERSION, PHP_VERSION_ID, PHP_SAPI]);'],
        capture_output=True, text=True, check=True)
    version, version_id, sapi = json.loads(probe.stdout)
    if version_id < 80100 or sapi != 'cli':
        parser.error('The isolated runner requires PHP CLI 8.1 or later')
    # runtime_test uses this local fixture port. Never reuse an unrelated listener.
    with socket.socket() as fixture:
        fixture.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        try:
            fixture.bind(('127.0.0.1', 18999))
        except OSError:
            parser.error('The local HTTP fixture port 18999 is already in use')

    source = Path(__file__).resolve().parent.parent
    suffix = secrets.token_hex(6)
    database = 'rundeftest' + suffix
    username = 'rundef_t_' + suffix
    password = secrets.token_hex(24)
    work = Path(tempfile.mkdtemp(prefix='rundef-tests-'))
    report = Path(tempfile.mkdtemp(prefix='rundef-test-results-'))
    report.chmod(0o700)
    created_database = created_user = False
    summary = {'php': version, 'source_commit': None, 'files': {}, 'results': [],
               'cleanup_errors': []}

    def mysql(sql):
        # Administrator access is used only for provisioning/cleanup. Tests receive
        # a separate identity with grants solely on the randomly named database.
        return subprocess.run(['sudo', '-n', 'mysql', '--batch', '--skip-column-names'],
                              input=sql, text=True, capture_output=True, check=True)

    def run(label, args, environment):
        start = time.monotonic()
        try:
            result = subprocess.run(args, cwd=work, env=environment, capture_output=True,
                                    text=True, timeout=600 if browser_mode else 300 if options.live_native_algorithm or options.live_math_paper else 180)
            output = result.stdout + result.stderr
            code = result.returncode
        except subprocess.TimeoutExpired as error:
            output = 'Suite exceeded its execution deadline.\n'
            for value in (error.stdout, error.stderr):
                if value:
                    output += value.decode(errors='replace') if isinstance(value, bytes) else value
            code = 124
        diagnostics = [line for line in output.splitlines() if any(
            marker in line.lower() for marker in ('deprecated:', 'warning:', 'fatal error:', '[fail]'))]
        (report / (label + '.log')).write_text(output)
        summary['results'].append({'suite': label, 'exit_code': code,
                                   'duration_seconds': round(time.monotonic() - start, 3),
                                   'diagnostics': diagnostics})
        print(f'{label}: exit={code}', flush=True)
        for line in output.splitlines():
            if 'Resultado:' in line or '[FAIL]' in line:
                print(line, flush=True)
        return code

    failure = None
    try:
        mysql('SELECT 1;')
        summary['source_commit'] = subprocess.check_output(
            ['git', 'rev-parse', 'HEAD'], cwd=source, text=True).strip()
        names = subprocess.check_output(
            ['git', 'ls-files', '--cached', '--others', '--exclude-standard', '-z'],
            cwd=source).decode().split('\0')
        # Copy executable source/fixtures only. Never copy local config, logs,
        # stored secrets, sessions, Git internals or data from the running instance.
        allowed_roots = {'src', 'scripts', 'tests', 'app', 'database', 'public'}
        allowed_files = {'bootstrap.php', 'index.php', 'config/app.php', 'config/database.php', '.htaccess'}
        for name in sorted(set(filter(None, names))):
            relative = Path(name)
            if relative.parts[0] not in allowed_roots and name not in allowed_files:
                continue
            original = source / relative
            if original.is_symlink():
                raise RuntimeError('Source symlinks are not allowed in the isolated copy')
            if not original.is_file():
                continue
            target = work / relative
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(original, target)
            summary['files'][name] = hashlib.sha256(target.read_bytes()).hexdigest()
        mysql(f'CREATE DATABASE `{database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;')
        created_database = True
        mysql(f"CREATE USER '{username}'@'localhost' IDENTIFIED BY '{password}';")
        created_user = True
        mysql(f"GRANT ALL PRIVILEGES ON `{database}`.* TO '{username}'@'localhost';")
        private_config = work / 'config/local.php'
        private_config.write_text(
            "<?php return ['host'=>'localhost','port'=>3306,'charset'=>'utf8mb4',"
            f"'database'=>'{database}','username'=>'{username}','password'=>'{password}'];\n")
        private_config.chmod(0o600)
        # Avoid inheriting provider credentials or deployment settings into tests.
        environment = {key: os.environ[key] for key in ('PATH', 'LANG', 'LC_ALL', 'TMPDIR')
                       if key in os.environ}
        environment.update({
            'RUNDEF_NON_INTERACTIVE': '1', 'RUNDEF_ADMIN_PASSWORD': secrets.token_hex(24),
            'RUNDEF_ENV': 'testing', 'RUNDEF_MASTER_KEY': secrets.token_hex(32),
            'VALIDATION_DATABASE': database,
        })
        command = [php, '-d', 'error_reporting=32767', '-d', 'display_errors=1',
                   '-d', 'log_errors=0', '-d', 'session.save_path=' + str(work)]
        if browser_mode:
            for name in ('browser_module', 'chromium'):
                if not Path(getattr(options, name)).is_absolute() or not Path(getattr(options, name)).is_file():
                    raise RuntimeError('Missing absolute browser dependency')
            environment.update({'RUNDEF_BROWSER_MODULE': options.browser_module, 'RUNDEF_CHROMIUM': options.chromium})
        if options.research_replay:
            candidate = work / 'research-replay-candidate.py'
            shutil.copyfile(options.research_replay, candidate)
            candidate.chmod(0o600)
            environment.update({'RUNDEF_RESEARCH_REPLAY': str(candidate), 'RUNDEF_EXPERIMENTS_ENABLED': '1'})
        if options.browser_replay:
            replay_file = work / 'browser-replay-input.json'
            shutil.copyfile(options.browser_replay, replay_file)
            replay_file.chmod(0o600)
            environment['RUNDEF_BROWSER_REPLAY'] = str(replay_file)
        if options.live_build or options.live_native_algorithm or options.live_math_paper:
            # The original service session stays in its protected directory. No
            # auth material is copied into source, fixtures or evidence. Only
            # this explicit opt-in runs PHP as the existing service account.
            environment.update({
                'RUNDEF_LIVE_BUILD': '1', 'RUNDEF_CODEX_HOME': '/var/lib/rundef/codex',
                'RUNDEF_LIVE_IMPROVEMENT': '1' if options.live_improvement else '0',
                'RUNDEF_LIVE_RESEARCH': '1' if options.live_research else '0',
                'RUNDEF_EXPERIMENTS_ENABLED': '1' if options.live_research else '0',
            })
        if options.live_native_algorithm:
            environment['RUNDEF_LIVE_NATIVE_ALGORITHM'] = '1'
        if options.live_math_paper:
            environment['RUNDEF_LIVE_MATH_PAPER'] = '1'
        if service_mode:
            work.chmod(0o770)
            subprocess.run(['sudo', '-n', 'chown', '-R', f'www-data:{os.getgid()}', str(work)], check=True)
            command = ['sudo', '-n', '-u', 'www-data',
                       '--preserve-env=' + ','.join(environment), '--'] + command
        if run('install', command + ['scripts/install.php', '--no-interaction'], environment):
            raise RuntimeError('Isolated installation failed')
        if run('migration_noop', command + ['scripts/migrate.php', '--only=006_application_releases.sql'], environment):
            raise RuntimeError('Migration idempotence check failed')
        seed = work / 'seed-test-definitions.php'
        seed.write_text('''<?php
$container = require __DIR__.'/bootstrap.php';
$db = $container->get('db');
if ($db->fetchOne('SELECT DATABASE() AS name')['name'] !== getenv('VALIDATION_DATABASE')) {
    throw new RuntimeException('Unexpected test database');
}
if (date_default_timezone_get() !== 'America/Argentina/Buenos_Aires') {
    throw new RuntimeException('Application timezone was not initialized');
}
// Existing queue/rate-limit timestamps must share PHP's wall-clock convention.
$clock = $db->fetchOne('SELECT NOW() AS time');
if (abs(strtotime($clock['time']) - time()) > 5) {
    throw new RuntimeException('PHP and MySQL clocks/timezones differ; align the test session before running suites');
}
$template = json_decode(file_get_contents(__DIR__.'/app/definitions/demo.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($template['definitions'] as $definition) $container->get('definitions')->save($definition);
echo "Isolated database and timezone verified; demo definitions loaded.\\n";
''')
        if run('seed', command + [str(seed)], environment):
            raise RuntimeError('Isolated fixture preparation failed')
        for suite in (['research_replay_acceptance'] if options.research_replay else ['live_math_paper_acceptance'] if options.live_math_paper else ['live_native_algorithm_acceptance'] if options.live_native_algorithm else ['live_research_acceptance'] if options.live_research else ['live_build_acceptance'] if options.live_build else ['browser_build_replay'] if options.browser_replay else [options.browser_suite] if options.browser_suite else options.suite or SUITES):
            run(suite, command + ['tests/' + suite + '.php'], environment)
    except Exception as error:
        # Do not print SQL, environment or exceptions containing generated passwords.
        failure = type(error).__name__
        print('Validation stopped: ' + failure + '. Review the suite logs if available.', file=sys.stderr)
    finally:
        if service_mode:
            try:
                subprocess.run(['sudo', '-n', 'chown', '-R', f'{os.getuid()}:{os.getgid()}', str(work)], check=True, capture_output=True)
            except Exception:
                summary['cleanup_errors'].append('live evidence/ownership')
        for evidence in (['live-evidence','browser-evidence'] if browser_mode else ['live-evidence'] if options.live_native_algorithm or options.live_math_paper else []) + ['benchmark-evidence']:
            if not (work / evidence).is_dir():
                continue
            try:
                shutil.copytree(work / evidence, report / evidence)
            except Exception:
                summary['cleanup_errors'].append('browser evidence')
        for created, sql, label in (
            (created_database, f'DROP DATABASE `{database}`;', 'database'),
            (created_user, f"DROP USER '{username}'@'localhost';", 'user'),
        ):
            if created:
                try:
                    mysql(sql)
                except Exception:
                    summary['cleanup_errors'].append(label)
                    print(f'Cleanup required for generated {label}: '
                          + (database if label == 'database' else username), file=sys.stderr)
        shutil.rmtree(work)
        summary['failure'] = failure
        (report / 'summary.json').write_text(json.dumps(summary, indent=2))
        print('Results: ' + str(report), flush=True)
    return int(bool(failure or summary['cleanup_errors'] or any(
        result['exit_code'] or result['diagnostics'] for result in summary['results'])))


if __name__ == '__main__':
    sys.exit(main())
