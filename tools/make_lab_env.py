"""Switch the intranet .env to the isolated SQLite lab and keep the old profile.

The original .env (HIMPRO 240 profile) is copied to .env.himpro-240.backup and
added to .gitignore. The lab profile never enables HIMPRO reads/writes.
"""
from pathlib import Path

app = Path(__file__).resolve().parents[1] / "intranet"
env = app / ".env"
backup = app / ".env.himpro-240.backup"
text = env.read_text(encoding="utf-8")

if not backup.exists():
    backup.write_text(text, encoding="utf-8")

def value_of(key: str) -> str:
    for line in text.splitlines():
        if line.startswith(key + "="):
            return line.split("=", 1)[1]
    return ""

app_key = value_of("APP_KEY")
bridge_key = value_of("LOCAL_BRIDGE_KEY")
if not app_key or not bridge_key:
    raise SystemExit("APP_KEY / LOCAL_BRIDGE_KEY missing from .env")

lab = [
    "APP_ENV=local",
    "APP_NAME=PDHQintranet",
    f"APP_KEY={app_key}",
    "APP_DEBUG=false",
    "APP_URL=http://localhost/pdhqflow/intranet/public",
    "LOG_CHANNEL=null",
    "",
    "# Isolated local lab: SQLite + synthetic pt.pt / pt.ptclass fixtures only.",
    "# Never turn on HIMPRO_* flags together with QFLOW_LAB_MODE=true.",
    "DB_CONNECTION=sqlite",
    "QFLOW_PROFILE=dedicated",
    "QFLOW_LAB_MODE=true",
    "QFLOW_INTRANET_ENABLED=false",
    "HIS_PCUCODE=10832",
    "",
    "SESSION_DRIVER=database",
    "SESSION_ENCRYPT=true",
    "SESSION_COOKIE=pdhq_intranet",
    "SESSION_LIFETIME=30",
    "CACHE_STORE=database",
    "QUEUE_CONNECTION=database",
    "MAIL_MAILER=array",
    "",
    f"LOCAL_BRIDGE_KEY={bridge_key}",
    "LOCAL_BRIDGE_ENABLED=false",
    "LOCAL_PORTAL=http://localhost/pdhqflow/cloud/public/",
    "",
    "HIMPRO_READ_ENABLED=false",
    "HIMPRO_WRITE_ENABLED=false",
    "HIMPRO_PATIENT_WRITE_ENABLED=false",
    "HIMPRO_VISIT_WRITE_ENABLED=false",
    "HIMPRO_QUEUE_WRITE_ENABLED=false",
    "HIMPRO_ALLOCATOR=",
    "HIMPRO_WRITE_DEFAULTS={}",
    "",
    "CLOUD_SYNC_ENABLED=false",
    "EMAIL_LIVE_SEND_ENABLED=false",
    "PRODUCTION_DEPLOY_ENABLED=false",
    "",
    "QFLOW_LAB_PASSWORD=QFlow-Lab-2026",
    "",
]
env.write_text("\n".join(lab), encoding="utf-8")
ign = app / ".gitignore"
gi = ign.read_text(encoding="utf-8")
if ".env.himpro-240.backup" not in gi:
    ign.write_text(gi.rstrip("\n") + "\n.env.himpro-240.backup\n", encoding="utf-8")
print("lab .env written; backup at", backup.name)
