"""CLI entrypoint for invoking BORDERWATCH analytics from Laravel queue workers or controllers."""

from __future__ import annotations

import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from borderwatch_analytics.engine import analyze_tenant_snapshot


def main() -> int:
    raw = sys.stdin.read()
    if not raw.strip():
        sys.stderr.write("Empty analytical snapshot input.\n")
        return 1

    snapshot = json.loads(raw)
    result = analyze_tenant_snapshot(snapshot)
    sys.stdout.write(json.dumps(result))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
