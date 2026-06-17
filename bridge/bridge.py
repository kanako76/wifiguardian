#!/usr/bin/env python3
"""WiFi Guardian Bridge — Relays dashboard overrides to Freebox API."""

import hashlib
import hmac
import json
import logging
import os
import signal
import ssl
import sys
import time
import urllib.request
import urllib.error

CONFIG_PATH = os.path.expanduser("~/.wifiguardian_bridge.json")
LOG_PATH = os.path.expanduser("~/Library/Logs/wifiguardian_bridge.log")

DEFAULT_CONFIG = {
    "dashboard_url": "https://example.com/wifiguardian",
    "sync_token": "YOUR_SYNC_TOKEN",
    "freebox_app_id": "fr.example.wifiguardian",
    "freebox_app_token": "YOUR_FREEBOX_APP_TOKEN",
    "freebox_api_url": "http://mafreebox.freebox.fr",
    "profile_id": 1,
    "poll_interval": 15,
}

# Globals
config = {}
fbx_session = None
fbx_session_time = 0
last_state = None  # track last applied state to avoid redundant calls
running = True

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
    handlers=[
        logging.FileHandler(LOG_PATH),
        logging.StreamHandler(),
    ],
)
log = logging.getLogger("wg-bridge")

# SSL context
ssl_ctx = ssl.create_default_context()


def load_config():
    global config
    if os.path.exists(CONFIG_PATH):
        with open(CONFIG_PATH) as f:
            config = json.load(f)
    else:
        config = DEFAULT_CONFIG.copy()
        os.makedirs(os.path.dirname(CONFIG_PATH), exist_ok=True)
        with open(CONFIG_PATH, "w") as f:
            json.dump(config, f, indent=2)
        log.info("Config created at %s — edit it with your credentials", CONFIG_PATH)


# ==================== DASHBOARD API ====================

def dashboard_get(action):
    """Call the dashboard sync API."""
    url = config["dashboard_url"] + "/api/sync.php?action=" + action
    req = urllib.request.Request(url)
    req.add_header("Authorization", "Bearer " + config["sync_token"])
    try:
        resp = urllib.request.urlopen(req, timeout=10, context=ssl_ctx)
        return json.loads(resp.read().decode())
    except Exception as e:
        log.error("Dashboard API error (%s): %s", action, e)
        return None


def dashboard_post(action, data):
    """POST to the dashboard sync API."""
    url = config["dashboard_url"] + "/api/sync.php?action=" + action
    body = json.dumps(data).encode()
    req = urllib.request.Request(url, data=body, method="POST")
    req.add_header("Authorization", "Bearer " + config["sync_token"])
    req.add_header("Content-Type", "application/json")
    try:
        resp = urllib.request.urlopen(req, timeout=10, context=ssl_ctx)
        return json.loads(resp.read().decode())
    except Exception as e:
        log.error("Dashboard POST error (%s): %s", action, e)
        return None


# ==================== FREEBOX API ====================

def fbx_request(method, path, data=None):
    """Make a Freebox API request."""
    url = config["freebox_api_url"] + "/api/v4" + path
    body = json.dumps(data).encode() if data else None
    req = urllib.request.Request(url, data=body, method=method)
    req.add_header("Content-Type", "application/json")
    if fbx_session:
        req.add_header("X-Fbx-App-Auth", fbx_session)
    try:
        resp = urllib.request.urlopen(req, timeout=10)
        return json.loads(resp.read().decode())
    except urllib.error.HTTPError as e:
        body = e.read().decode()
        try:
            return json.loads(body)
        except:
            log.error("Freebox HTTP %d: %s", e.code, body[:200])
            return None
    except Exception as e:
        log.error("Freebox API error: %s", e)
        return None


def fbx_login():
    """Authenticate to Freebox, return session token."""
    global fbx_session, fbx_session_time

    # Reuse session if less than 20 minutes old
    if fbx_session and (time.time() - fbx_session_time) < 1200:
        return True

    resp = fbx_request("GET", "/login/")
    if not resp or not resp.get("success"):
        log.error("Freebox login challenge failed")
        return False

    challenge = resp["result"]["challenge"]
    token = config["freebox_app_token"].encode()
    password = hmac.new(token, challenge.encode(), hashlib.sha1).hexdigest()

    resp = fbx_request("POST", "/login/session/", {
        "app_id": config["freebox_app_id"],
        "password": password,
    })

    if not resp or not resp.get("success"):
        log.error("Freebox session failed: %s", resp)
        fbx_session = None
        return False

    fbx_session = resp["result"]["session_token"]
    fbx_session_time = time.time()
    return True


def fbx_get_profile():
    """Get current Freebox network_control profile state."""
    if not fbx_login():
        return None
    pid = config["profile_id"]
    resp = fbx_request("GET", "/network_control/%d/" % pid)
    if not resp or not resp.get("success"):
        return None
    return resp["result"]


def fbx_set_override(override, mode=None, macs=None):
    """Set or clear the Freebox profile override."""
    if not fbx_login():
        return False

    pid = config["profile_id"]
    data = {"override": override}
    if macs:
        data["macs"] = macs
    if override and mode:
        data["override_mode"] = mode

    resp = fbx_request("PUT", "/network_control/%d/" % pid, data)
    if resp and resp.get("success"):
        return True
    log.error("Freebox set_override failed: %s", resp)
    return False


# ==================== MAIN LOOP ====================

def compute_desired_state(rules_data):
    """Determine what Freebox override state should be based on dashboard data."""
    devices = rules_data.get("devices", [])
    if not devices:
        return {"override": False, "reason": "no_devices"}

    # Check if any device has a manual override
    override_devices = [d for d in devices if d.get("reason") == "override"]

    if not override_devices:
        # No manual overrides — let Freebox schedule handle it
        return {"override": False, "reason": "schedule"}

    # Manual override active
    any_unblock = any(not d["should_block"] for d in override_devices)
    if any_unblock:
        return {"override": True, "mode": "allowed", "reason": "manual_unblock"}
    else:
        return {"override": True, "mode": "denied", "reason": "manual_block"}


def sync_once():
    """One sync cycle."""
    global last_state

    # 1. Get rules and effective status from dashboard
    rules_data = dashboard_get("get_rules")
    if not rules_data:
        return

    # 2. Compute desired Freebox state
    desired = compute_desired_state(rules_data)

    # 3. Skip if state hasn't changed
    if desired == last_state:
        return

    log.info("State change: %s -> %s", last_state, desired)

    # 4. Get current Freebox state
    profile = fbx_get_profile()
    if not profile:
        log.error("Cannot reach Freebox")
        return

    current_override = profile.get("override", False)
    current_mode = profile.get("override_mode", "allowed")
    macs = profile.get("macs", [])

    # 5. Apply if different
    need_update = False

    if desired["override"]:
        if not current_override or current_mode != desired["mode"]:
            need_update = True
    else:
        if current_override:
            need_update = True

    if need_update:
        if desired["override"]:
            ok = fbx_set_override(True, desired["mode"], macs)
            action_str = "override %s" % desired["mode"]
        else:
            ok = fbx_set_override(False, macs=macs)
            action_str = "clear override (schedule)"

        if ok:
            log.info("Applied: %s", action_str)
            last_state = desired

            # Report to dashboard
            report_actions = []
            for d in rules_data.get("devices", []):
                if d.get("reason") == "override":
                    report_actions.append({
                        "device_id": d["id"],
                        "action": "block" if d["should_block"] else "unblock",
                        "success": True,
                    })
            if report_actions:
                dashboard_post("report_status", {"actions": report_actions})
        else:
            log.error("Failed to apply: %s", action_str)
    else:
        last_state = desired


def handle_signal(sig, frame):
    global running
    log.info("Shutting down (signal %d)", sig)
    running = False


def main():
    global running

    signal.signal(signal.SIGTERM, handle_signal)
    signal.signal(signal.SIGINT, handle_signal)

    load_config()
    log.info("WiFi Guardian Bridge started (poll every %ds)", config["poll_interval"])
    log.info("Dashboard: %s", config["dashboard_url"])
    log.info("Freebox: %s", config["freebox_api_url"])

    # Quick test: can we reach Freebox?
    if fbx_login():
        log.info("Freebox connection OK")
    else:
        log.warning("Cannot reach Freebox — will retry")

    while running:
        try:
            sync_once()
        except Exception as e:
            log.error("Sync error: %s", e, exc_info=True)

        # Sleep in small intervals to respond to signals
        for _ in range(config["poll_interval"]):
            if not running:
                break
            time.sleep(1)

    log.info("Bridge stopped")


if __name__ == "__main__":
    main()
