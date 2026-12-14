#!/usr/bin/env python3
"""Công cụ kiểm tra tự động mức độ sẵn sàng Mã nguồn mở (OSS Readiness Checker).

Sử dụng bởi AI Agent (Skill: oss-dev-agent) ở Bước 1 (khảo sát) và Bước 4 (xác minh trước commit).

Cách chạy:
    python scripts/check_oss_readiness.py [duong_dan_repo]
"""

from __future__ import annotations

import os
from pathlib import Path
import re
import sys

# Các thư mục bỏ qua khi quét mã nguồn
SKIP_DIRS = {
    ".git",
    ".venv",
    "venv",
    "node_modules",
    "vendor",
    "__pycache__",
    ".pytest_cache",
    ".mypy_cache",
    "storage",
    ".local_tools",
}

# Các mẫu nhận diện bí mật bị rò rỉ trong mã nguồn
SECRET_PATTERNS = [
    ("GitHub Token", re.compile(r"\b(?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{20,}\b")),
    ("GitHub Fine-Grained PAT", re.compile(r"\bgithub_pat_[A-Za-z0-9_]{20,}\b")),
    ("AWS Access Key", re.compile(r"\bAKIA[0-9A-Z]{16}\b")),
    ("Private Key Header", re.compile(r"-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----")),
    ("OpenAI / Anthropic Key", re.compile(r"\bsk-(?:proj-|ant-)?[A-Za-z0-9_-]{24,}\b")),
]

TEXT_EXTENSIONS = {
    ".py", ".php", ".js", ".ts", ".tsx", ".jsx", ".json", ".yml", ".yaml",
    ".md", ".txt", ".sh", ".ps1", ".sql", ".html", ".css", ".xml", ".ini", ".toml", ".csv",
}


def check_file_exists(root: Path, rel_paths: list[str]) -> Path | None:
    for rel in rel_paths:
        p = root / rel
        if p.is_file():
            return p
    return None


def check_readme_order(readme_path: Path) -> tuple[str, str]:
    text = readme_path.read_text(encoding="utf-8", errors="ignore")
    lower = text.lower()
    install_match = re.search(r"^#{1,3}\s+.*(?:cài đặt|install|quick\s*start|getting\s*started|khởi chạy)", lower, re.M)
    arch_match = re.search(r"^#{1,3}\s+.*(?:kiến trúc|architecture|system\s*design)", lower, re.M)
    if not install_match:
        return "WARN", "README.md chưa có mục tiêu đề rõ ràng về Cài đặt / Quick Start."
    if arch_match and install_match.start() > arch_match.start():
        return "WARN", "README.md đang đặt mục Kiến trúc trước mục Cài đặt (nên đưa Cài đặt lên đầu)."
    return "PASS", "README.md có mục Cài đặt rõ ràng và đặt trước mục Kiến trúc."


def check_gitignore(gitignore_path: Path) -> tuple[str, str]:
    content = gitignore_path.read_text(encoding="utf-8", errors="ignore")
    missing = []
    if not re.search(r"(^|\n)\.env(\s|$)", content):
        missing.append(".env")
    if not re.search(r"(\.venv|venv|node_modules|vendor)", content):
        missing.append("venv/node_modules/vendor")
    if missing:
        return "WARN", f".gitignore nên bổ sung: {', '.join(missing)}"
    return "PASS", ".gitignore đã loại trừ .env và thư mục môi trường/phụ thuộc."


def scan_secrets(root: Path) -> list[str]:
    findings: list[str] = []
    for dirpath, dirnames, filenames in os.walk(root):
        dirnames[:] = [d for d in dirnames if d not in SKIP_DIRS]
        for fname in filenames:
            if fname == ".env":
                continue  # .env cục bộ được loại trừ bởi .gitignore
            fpath = Path(dirpath) / fname
            if fpath.suffix.lower() not in TEXT_EXTENSIONS:
                continue
            try:
                if fpath.stat().st_size > 1_500_000:
                    continue
                content = fpath.read_text(encoding="utf-8", errors="ignore")
            except OSError:
                continue
            rel = fpath.relative_to(root).as_posix()
            for label, pattern in SECRET_PATTERNS:
                if pattern.search(content):
                    findings.append(f"{rel} ({label})")
    return findings


def run_audit(repo_dir: Path) -> int:
    if not repo_dir.is_dir():
        print(f"[FAIL] Không tìm thấy thư mục: {repo_dir}")
        return 1

    checks: list[tuple[str, str, str]] = []

    # 1. README.md
    readme = check_file_exists(repo_dir, ["README.md", "readme.md"])
    if readme:
        status, msg = check_readme_order(readme)
        checks.append(("README.md", status, msg))
    else:
        checks.append(("README.md", "FAIL", "Thiếu tệp README.md ở thư mục gốc."))

    # 2. LICENSE
    lic = check_file_exists(repo_dir, ["LICENSE", "LICENSE.md", "LICENSE.txt"])
    if lic and lic.stat().st_size > 50:
        first_line = lic.read_text(encoding="utf-8", errors="ignore").strip().splitlines()[0]
        checks.append(("LICENSE", "PASS", f"Có giấy phép mã nguồn mở ({first_line[:60]})."))
    else:
        checks.append(("LICENSE", "FAIL", "Thiếu tệp LICENSE hợp lệ ở thư mục gốc."))

    # 3. CONTRIBUTING.md
    contrib = check_file_exists(repo_dir, ["CONTRIBUTING.md", ".github/CONTRIBUTING.md"])
    if contrib:
        checks.append(("CONTRIBUTING.md", "PASS", "Có hướng dẫn quy trình đóng góp (Issue/Branch/PR)."))
    else:
        checks.append(("CONTRIBUTING.md", "WARN", "Chưa có CONTRIBUTING.md hướng dẫn đóng góp."))

    # 4. THIRD_PARTY_LICENSES.md
    tpl = check_file_exists(repo_dir, ["THIRD_PARTY_LICENSES.md", "NOTICE", "NOTICE.md"])
    if tpl:
        checks.append(("Third-party Licenses", "PASS", f"Có bảng ghi công/giấy phép bên thứ ba ({tpl.name})."))
    else:
        checks.append(("Third-party Licenses", "WARN", "Nên bổ sung THIRD_PARTY_LICENSES.md ghi rõ nguồn thư viện/dữ liệu."))

    # 5. .gitignore
    gi = check_file_exists(repo_dir, [".gitignore"])
    if gi:
        status, msg = check_gitignore(gi)
        checks.append((".gitignore", status, msg))
    else:
        checks.append((".gitignore", "FAIL", "Thiếu .gitignore (nguy cơ đẩy nhầm .env, cache, venv)."))

    # 6. .env.example
    env_ex = check_file_exists(repo_dir, [".env.example", ".env.sample"])
    if env_ex:
        checks.append((".env.example", "PASS", f"Có mẫu cấu hình môi trường an toàn ({env_ex.name})."))
    else:
        checks.append((".env.example", "WARN", "Chưa có .env.example hướng dẫn biến môi trường."))

    # 7. Kiểm thử tự động
    has_tests = (repo_dir / "tests").is_dir() or (repo_dir / "test").is_dir()
    if has_tests:
        test_files = list((repo_dir / ("tests" if (repo_dir / "tests").is_dir() else "test")).rglob("*test*"))
        checks.append(("Automated Tests", "PASS", f"Có thư mục kiểm thử tự động ({len(test_files)} tệp test)."))
    else:
        checks.append(("Automated Tests", "WARN", "Chưa phát hiện thư mục tests/ kiểm thử tự động."))

    # 8. Script dựng/chạy tái lập
    has_scripts = (repo_dir / "scripts").is_dir() or (repo_dir / "Makefile").is_file() or (repo_dir / "Dockerfile").is_file()
    if has_scripts:
        checks.append(("Reproducible Setup", "PASS", "Có script/tệp tự động hóa cài đặt & khởi chạy."))
    else:
        checks.append(("Reproducible Setup", "WARN", "Chưa có scripts/ hoặc Makefile/Dockerfile để chạy tái lập."))

    # 9. Quét lộ bí mật
    leaks = scan_secrets(repo_dir)
    if not leaks:
        checks.append(("Secret Scan", "PASS", "Không phát hiện API key/token/private key rò rỉ trong mã nguồn."))
    else:
        checks.append(("Secret Scan", "FAIL", f"Phát hiện nghi ngờ rò rỉ bí mật: {', '.join(leaks[:5])}"))

    # 10. Workspace AI Agent Skill
    skill_files = list(repo_dir.glob(".agents/skills/*/SKILL.md")) + list(repo_dir.glob("SKILL.md"))
    if skill_files:
        checks.append(("AI Agent Skill", "PASS", f"Đã tích hợp Skill cho AI Agent ({skill_files[0].relative_to(repo_dir).as_posix()})."))
    else:
        checks.append(("AI Agent Skill", "WARN", "Chưa có .agents/skills/<name>/SKILL.md cho AI Agent."))

    # In báo cáo
    print(f"=== OSS READINESS AUDIT: {repo_dir.resolve()} ===")
    pass_cnt = warn_cnt = fail_cnt = 0
    for name, status, msg in checks:
        if status == "PASS":
            pass_cnt += 1
        elif status == "WARN":
            warn_cnt += 1
        else:
            fail_cnt += 1
        print(f"[{status:4}] {name:22} | {msg}")

    print("-" * 78)
    print(f"Tổng kết: PASS={pass_cnt}/{len(checks)} | WARN={warn_cnt} | FAIL={fail_cnt}")
    return 1 if fail_cnt > 0 else 0


if __name__ == "__main__":
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    target = Path(sys.argv[1]) if len(sys.argv) > 1 else Path.cwd()
    sys.exit(run_audit(target))
