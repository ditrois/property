"""Fail closed if repository CI ownership or hosted-runner boundaries drift.

This checks canonical workflow configuration only. It does not parse private
data, fetch another repository, register runners, or operate a deployment.
"""
import argparse
import json
from pathlib import Path
import re
import sys

PUBLIC_CI = {
    "ci.yml": {"pull_request", "push"},
    "generic-application-ci.yml": {"pull_request", "push"},
    "build-only-rehearsal.yml": {"pull_request", "workflow_run"},
}
PUBLIC_OPERATIONS = {"private-auction-ingest-implementation.yml"}
PRIVATE_OPERATIONS = {"monitor-ovh.yml", "ingest-staged-lelang.yml"}
HOSTED_LINUX = {"ubuntu-24.04", "ubuntu-latest"}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def events(source):
    lines = source.splitlines()
    heads = [i for i, line in enumerate(lines) if re.fullmatch(r"(?:on|'on'|\"on\"):\s*", line)]
    require(len(heads) == 1, "A single canonical workflow event block is required")
    result = set()
    for line in lines[heads[0] + 1:]:
        if line and not line[0].isspace() and not line.startswith("#"):
            break
        match = re.match(r"^  ([a-z_]+):(?:\s|$)", line)
        if match:
            result.add(match.group(1))
    require(result, "Workflow events are missing")
    return result


def validate(role, workflows):
    require(role in {"public", "private"}, "Unknown repository role")
    require(type(workflows) is dict and all(type(k) is str and type(v) is str for k, v in workflows.items()),
            "Workflow text inventory is required")
    expected = set(PUBLIC_CI) | PUBLIC_OPERATIONS if role == "public" else PRIVATE_OPERATIONS
    require(set(workflows) == expected, "Unexpected workflow inventory for repository role")
    jobs = 0
    for name, source in sorted(workflows.items()):
        triggers = events(source)
        if role == "private":
            require(triggers <= {"push", "schedule", "workflow_dispatch"},
                    "The private repository may only retain operational callers")
            continue
        if name in PUBLIC_OPERATIONS:
            require(triggers == {"workflow_call"}, "The public operational implementation must remain callable-only")
            continue
        require(triggers == PUBLIC_CI[name], "Public CI event scope changed")
        require(not re.search(r"\bsecrets\s*(?:\.|\[|:)", source, re.IGNORECASE),
                "Public CI must not receive repository secrets")
        runners = re.findall(r"^\s+runs-on:\s*([^\n]*)$", source, re.MULTILINE)
        require(runners, "CI jobs must declare a fixed GitHub-hosted runner")
        for runner in runners:
            value = runner.split(" #", 1)[0].strip()
            if len(value) >= 2 and value[0] == value[-1] and value[0] in {"'", '"'}:
                value = value[1:-1]
            require(value in HOSTED_LINUX, "CI may only use a fixed standard GitHub-hosted Linux runner")
        jobs += len(runners)
    return {"repository_role": role, "ci_workflows": len(PUBLIC_CI) if role == "public" else 0,
            "ci_jobs": jobs, "operational_workflows": len(PUBLIC_OPERATIONS if role == "public" else PRIVATE_OPERATIONS),
            "private_payload_read": False, "network_requests": 0, "deployment_performed": False}


def inspect(root, role):
    directory = Path(root) / ".github/workflows"
    require(directory.is_dir() and not directory.is_symlink(), "Workflow directory must be a real directory")
    paths = sorted([*directory.glob("*.yml"), *directory.glob("*.yaml")])
    require(all(p.is_file() and not p.is_symlink() for p in paths), "Workflow links are not allowed")
    return validate(role, {p.name: p.read_text() for p in paths})


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--root", type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument("--role", choices=("public", "private"), default="public")
    args = parser.parse_args()
    try:
        result = inspect(args.root, args.role)
    except ValueError as error:
        print(str(error), file=sys.stderr)
        return 1
    print(json.dumps(result, sort_keys=True))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
