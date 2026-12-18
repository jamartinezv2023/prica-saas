#!/usr/bin/env python3
"""GitHub-hosted disposable integration runner; never targets a user database."""
import json
import os
import secrets
import subprocess
import sys
import tempfile
import time
import xml.etree.ElementTree as ET
from pathlib import Path

GROUPS = {
    "Teacher/ExperienceFunctionalHttpTest.php": ["prica_experience_b606"],
    "Teacher/ProjectFunctionalHttpTest.php": ["prica_project_b605"],
    "Teacher/ImprovementFunctionalHttpTest.php": ["prica_improvement_b604"],
    "Teacher/PedagogicalFunctionalHttpTest.php": ["prica_pedagogical_b603"],
    "Teacher/AreaFunctionalHttpTest.php": ["prica_area_b602"],
    "Teacher/TeacherFunctionalHttpTest.php": ["prica_teacher_b6"],
    "EducationRegistry/IcfesAggregatedXlsxReaderTest.php": [],
    "Infrastructure/Database/MariaDBContainerSmokeTest.php": ["prica_smoke"],
    "Infrastructure/Domain/DomainPersistenceFlowTest.php": ["prica_domain_flow"],
    "Infrastructure/Environment/ReproducibleDatabaseEnvironmentTest.php": ["prica_reproducible","prica_isolation","prica_isolation"],
    "Infrastructure/Identity/ApiAccessTokenPersistenceTest.php": ["prica_api_access_token"],
    "Infrastructure/Migrations/MigrationsFromZeroTest.php": ["prica_migrations"],
    "Infrastructure/Sync/AtomicSyncRollbackTest.php": ["prica_sync_rollback"],
    "Infrastructure/Sync/DoctrineSyncChangeFeedTest.php": ["prica_sync_change_feed"],
    "Infrastructure/Sync/MultiOperationEnvelopeIntegrationTest.php": ["prica_sync_multi_envelope"],
    "Infrastructure/Sync/PullSyncServiceIntegrationTest.php": ["prica_pull_sync_service"],
    "Infrastructure/Sync/SyncJournalPersistenceTest.php": ["prica_sync_journal"],
    "Student360/Student360HttpE2ETest.php": ["prica_student360_b2"],
}
ENV = {
    "APP_ENV":"test","APP_DEBUG":"0","APP_SECRET":"isolated-integration-only",
    "DATABASE_URL":"mysql://invalid:invalid@127.0.0.1:1/prica_invalid?serverVersion=mariadb-10.11.0&charset=utf8mb4",
    "DEFAULT_URI":"http://localhost","KERNEL_CLASS":"App\\Kernel","MAILER_DSN":"null://null",
    "TRUSTED_HOSTS":r"^(localhost|127\.0\.0\.1)$","TRUSTED_PROXIES":"127.0.0.1",
    "PRICA_MFA_KEY":"AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=",
    "APP_RUNTIME_OPTIONS":'{"disable_dotenv":true}',"HOME":"/tmp","COMPOSER_HOME":"/tmp/composer",
    "XDEBUG_MODE":"off","SHELL":"/bin/bash",
}
DOCKER=["docker","--host","unix:///var/run/docker.sock"]

def cmd(*args):
    r=subprocess.run([*DOCKER,*args],capture_output=True,text=True,timeout=900)
    if r.returncode: raise RuntimeError("DOCKER_COMMAND_FAILED_"+args[0])
    return r.stdout.strip()

def must(value,code):
    if not value: raise RuntimeError(code)

def counts(path):
    root=ET.parse(path).getroot()
    cases=root.findall(".//testcase")
    failures=root.findall(".//failure")+root.findall(".//error")+root.findall(".//skipped")
    return len(cases),len(failures)

def main():
    must(os.environ.get("GITHUB_ACTIONS")=="true" and os.environ.get("RUNNER_ENVIRONMENT")=="github-hosted" and os.environ.get("RUNNER_OS")=="Linux","GITHUB_HOSTED_LINUX_REQUIRED")
    root=Path.cwd().resolve()
    must(root==Path(os.environ["GITHUB_WORKSPACE"]).resolve(),"WORKSPACE_MISMATCH")
    actual={p.relative_to(root/"tests/Integration").as_posix() for p in (root/"tests/Integration").rglob("*Test.php")}
    must(actual==set(GROUPS),"INTEGRATION_INVENTORY_CHANGED")
    must((root/"vendor/autoload.php").is_file(),"VENDOR_MISSING")
    out=root/"var/test-results/integration";out.mkdir(parents=True,exist_ok=True)
    run=secrets.token_hex(16)
    image="prica-ci-qa:"+run
    cmd("build","--target","base","-t",image,"-f","deploy/docker/Dockerfile",".")
    qa=cmd("image","inspect","--format","{{.Id}}",image)
    cmd("pull","mariadb:10.11")
    dbimage=cmd("image","inspect","--format","{{.Id}}","mariadb:10.11")
    allpass=True;total=0
    with tempfile.TemporaryDirectory(prefix="prica-ci-") as td:
        work=Path(td)
        for i,(test,prefixes) in enumerate(GROUPS.items(),1):
            name=f"prica-ci-{run}-{i}"; network=name+"-net"; containers=[]; leases=[]; redactions=[]
            manifest=work/(name+".json")
            try:
                if prefixes:
                    cmd("network","create","--internal","--label",f"prica.run={run}",network)
                    must(cmd("network","inspect","--format","{{.Internal}}",network)=="true","NETWORK_NOT_INTERNAL")
                else: network="none"
                for slot,prefix in enumerate(prefixes):
                    identity=secrets.token_hex(8);host="prica-db-"+identity
                    lease={"id":identity,"prefix":prefix,"host":host,"port":3306+slot,"database":prefix+"_"+identity,"username":"qa_"+identity,"password":secrets.token_hex(20)}
                    password=secrets.token_hex(24);redactions.extend([password,lease["password"]])
                    env=work/(host+".env")
                    env.write_text(f"MARIADB_DATABASE={lease['database']}\nMARIADB_USER={lease['username']}\nMARIADB_PASSWORD={lease['password']}\nMARIADB_ROOT_PASSWORD={password}\n")
                    env.chmod(0o600)
                    try:
                        cmd("create","--name",host,"--hostname",host,"--network",network,"--network-alias",host,"--label",f"prica.run={run}","--env-file",str(env),dbimage,f"--port={lease['port']}")
                        containers.append(host)
                    finally: env.unlink(missing_ok=True)
                    cmd("start",host);must(cmd("port",host)=="","DB_PORT_EXPOSED")
                    for _ in range(120):
                        probe=subprocess.run([*DOCKER,"exec",host,"bash","-c",'MYSQL_PWD="$MARIADB_PASSWORD" mariadb --protocol=TCP -h 127.0.0.1 -P "$1" -u "$MARIADB_USER" "$MARIADB_DATABASE" -Nse "SELECT 1"',"probe",str(lease["port"])],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=15)
                        if probe.returncode==0: break
                        time.sleep(1)
                    else: raise RuntimeError("DB_READY_TIMEOUT")
                    leases.append(lease)
                args=["create","--name",name,"--label",f"prica.run={run}","--network",network,"--user",f"{os.getuid()}:{os.getgid()}","--cap-drop","ALL","--security-opt","no-new-privileges","--mount",f"type=bind,source={root},target=/app","--workdir","/app","--entrypoint","/bin/bash"]
                for k,v in ENV.items(): args.extend(["--env",f"{k}={v}"])
                if prefixes:
                    manifest.write_text(json.dumps({"run":run,"leases":leases}));manifest.chmod(0o400)
                    args.extend(["--mount",f"type=bind,source={manifest},target=/prica-qa/leases.json,readonly","--env",f"PRICA_QA_RUN_ID={run}"])
                report=out/f"{i:02d}.xml"
                cmd(*args,qa,"-c",'set -Eeuo pipefail; exec "$@"',"qa","php","vendor/bin/phpunit","-c","phpunit.integration.xml","tests/Integration/"+test,"--no-coverage","--do-not-cache-result","--fail-on-skipped","--fail-on-incomplete","--fail-on-risky","--fail-on-warning","--fail-on-deprecation","--log-junit","/app/"+report.relative_to(root).as_posix())
                containers.append(name)
                mounts=json.loads(cmd("inspect","--format","{{json .Mounts}}",name))
                must({m["Destination"] for m in mounts}==({"/app","/prica-qa/leases.json"} if prefixes else {"/app"}),"UNEXPECTED_MOUNTS")
                must(not prefixes or any(m["Destination"]=="/prica-qa/leases.json" and not m["RW"] for m in mounts),"LEASE_NOT_READONLY")
                result=subprocess.run([*DOCKER,"start","-a",name],capture_output=True,text=True,timeout=900)
                log=result.stdout+result.stderr
                if report.exists():
                    data=report.read_text()
                    for secret in redactions:data=data.replace(secret,"[REDACTED]")
                    report.write_text(data)
                    count,failed=counts(report)
                else:count,failed=0,1
                for secret in redactions:log=log.replace(secret,"[REDACTED]")
                print(log,flush=True)
                ok=result.returncode==0 and failed==0 and count==(2 if "ReproducibleDatabaseEnvironment" in test else 1)
                total+=count;allpass=allpass and ok
                print(f"{test}: tests={count}, pass={ok}",flush=True)
            finally:
                manifest.unlink(missing_ok=True)
                for container in reversed(containers):cmd("rm","-f","-v",container)
                if prefixes:cmd("network","rm",network)
    print(f"INTEGRATION_TESTS={total} PASS={allpass and total==19}")
    return 0 if allpass and total==19 else 1

if __name__=="__main__":
    try:sys.exit(main())
    except Exception as error:
        print("INTEGRATION_BLOCKED="+type(error).__name__,file=sys.stderr)
        sys.exit(1)
