#!/bin/bash
# Ressourcen-Wächter für CT 105 (PMS). Cron: */5 * * * * root /usr/local/sbin/ct105-watchdog.sh
# DRY_RUN=1 -> nur protokollieren, nichts ändern.
set -u
CT=105; LOG=/var/log/ct105-watchdog.log; STATE=/var/lib/ct105-watchdog; mkdir -p "$STATE"
MAX_MEM=4096; MAX_CORES=4; MAX_DISK=40
MEM_STEP=512; DISK_STEP=5
HOST_MIN_FREE_MEM=1024   # MB, die der Host nach Erhöhung mind. frei haben muss (Schutz CT 107)
HOST_MIN_FREE_DISK=10    # GB im Thin-Pool nach Erhöhung
DRY=${DRY_RUN:-0}
log(){ echo "$(date '+%F %T') [$([ $DRY = 1 ] && echo DRY || echo LIVE)] $*" >> "$LOG"; }
act(){ log "AKTION: $*"; [ $DRY = 1 ] || "$@" >>"$LOG" 2>&1; }
# Zähler: wie viele Läufe in Folge über Schwelle (5-Min-Takt)
streak(){ f="$STATE/$1"; if [ "$2" = 1 ]; then n=$(( $(cat "$f" 2>/dev/null || echo 0)+1 )); else n=0; fi; echo $n >"$f"; echo $n; }

pct status $CT | grep -q running || { log "CT $CT läuft nicht"; exit 0; }
cfg=$(pct config $CT)
mem=$(awk '/^memory:/{print $2}' <<<"$cfg"); cores=$(awk '/^cores:/{print $2}' <<<"$cfg")
disk=$(grep -oP '^rootfs:.*size=\K[0-9]+' <<<"$cfg")

# Messwerte im Container
read mt mu < <(pct exec $CT -- free -m | awk '/^Mem:/{print $2, $3}')
mem_pct=$(( mu*100/mt ))
load=$(pct exec $CT -- cut -d' ' -f1 /proc/loadavg)
cpu_pct=$(awk -v l="$load" -v c="$cores" 'BEGIN{printf "%d", l*100/c}')
disk_pct=$(pct exec $CT -- df --output=pcent / | tail -1 | tr -dc 0-9)
host_free=$(free -m | awk '/^Mem:/{print $7}')
pool_free=$(lvs --noheadings --units g --nosuffix -o lv_size,data_percent pve/data 2>/dev/null | awk '{printf "%d", $1*(100-$2)/100}')
log "Status: RAM ${mem_pct}% von ${mem}MB, CPU ${cpu_pct}% (${cores} Kerne), Disk ${disk_pct}% von ${disk}G, Host frei ${host_free}MB, Pool frei ${pool_free:-?}G"

# RAM > 85 % für 10 Min (2 Läufe)
if [ $(streak mem $([ $mem_pct -gt 85 ] && echo 1 || echo 0)) -ge 2 ] && [ $mem -lt $MAX_MEM ]; then
  if [ $(( host_free - MEM_STEP )) -ge $HOST_MIN_FREE_MEM ]; then
    new=$(( mem+MEM_STEP > MAX_MEM ? MAX_MEM : mem+MEM_STEP )); act pct set $CT -memory $new; echo 0 >"$STATE/mem"
  else log "RAM-Erhöhung abgelehnt: Host hat zu wenig frei"; fi
fi
# CPU > 90 % für 15 Min (3 Läufe)
if [ $(streak cpu $([ $cpu_pct -gt 90 ] && echo 1 || echo 0)) -ge 3 ] && [ $cores -lt $MAX_CORES ]; then
  hostload=$(awk -v n=$(nproc) '{printf "%d", $1*100/n}' /proc/loadavg)
  if [ $hostload -lt 75 ]; then act pct set $CT -cores $((cores+1)); echo 0 >"$STATE/cpu"
  else log "CPU-Erhöhung abgelehnt: Host-Last ${hostload}%"; fi
fi
# Disk > 80 % (sofort, nur wachsen)
if [ $disk_pct -gt 80 ] && [ $disk -lt $MAX_DISK ]; then
  if [ -n "$pool_free" ] && [ $(( pool_free - DISK_STEP )) -ge $HOST_MIN_FREE_DISK ]; then
    step=$(( disk+DISK_STEP > MAX_DISK ? MAX_DISK-disk : DISK_STEP )); act pct resize $CT rootfs +${step}G
  else log "Disk-Erhöhung abgelehnt: Thin-Pool zu voll"; fi
fi
