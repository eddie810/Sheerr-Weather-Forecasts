#!/bin/bash
# Rebuild the Sheerr Control Room snapshot (artifact 30be8e65-2ee7-4ff8-a4b4-17a09eadf14f).
# Writes $D/snap.json ({"data": ...}); the caller saves it as snap/current with db_write_files.
# Usage: bash tools/control_room_refresh.sh [data dir, default ~/control-room-data]
set -e
R=$(cd "$(dirname "$0")/.." && pwd)
D=${1:-$HOME/control-room-data}
mkdir -p "$D"
python3 "$R/tools/control_room_snapshot.py" "$D/raw.json" "$R/tools/control_room_tasks.json" >/dev/null
python3 -c "import json;d=json.load(open('$D/raw.json'));json.dump({'data':d},open('$D/snap.json','w'));print({k:(v.get('ok') if isinstance(v,dict) else v) for k,v in d.items()})"
echo "snap=$D/snap.json"
