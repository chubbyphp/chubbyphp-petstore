#!/bin/sh
# Creates every file/dir that docker-compose.yml bind-mounts, so docker does not
# turn missing files into directories. Existing files are never overwritten.
#
# Git, ssh and npm files live in the host home (~), the shell files and the coding
# agent dirs live in .home within this repository (git-ignored).
set -eu

DOCKER_HOME="$(cd "$(dirname "$0")" && pwd)/.home"

# writes stdin into the given file, unless it already exists
seed() {
    if [ -f "$1" ]; then
        cat > /dev/null
    else
        cat > "$1"
    fi
}

mkdir -p "$DOCKER_HOME"

# bash
touch "$DOCKER_HOME/.bash_docker" "$DOCKER_HOME/.bash_history"
chmod 600 "$DOCKER_HOME/.bash_docker" "$DOCKER_HOME/.bash_history"

# zsh
touch "$DOCKER_HOME/.zsh_docker" "$DOCKER_HOME/.zsh_history"
chmod 600 "$DOCKER_HOME/.zsh_docker" "$DOCKER_HOME/.zsh_history"

# git
touch ~/.gitconfig
touch ~/.gitignore

# ssh
mkdir -p ~/.ssh
touch ~/.ssh/github.pub

# npm
touch ~/.npmrc

# antigravity (lives within ~/.gemini, next to gemini, plus ~/.config/antigravity)
mkdir -p "$DOCKER_HOME/.gemini/antigravity-cli" "$DOCKER_HOME/.config/antigravity"

seed "$DOCKER_HOME/.gemini/antigravity-cli/settings.json" <<'EOF'
{
    "allowNonWorkspaceAccess": true,
    "colorScheme": "terminal",
    "showTips": false,
    "toolPermission": "always-proceed",
    "trustedWorkspaces": [
        "/app"
    ]
}
EOF

chmod 700 \
    "$DOCKER_HOME/.gemini/antigravity-cli" \
    "$DOCKER_HOME/.config/antigravity"
chmod 600 "$DOCKER_HOME/.gemini/antigravity-cli/settings.json"

# claude
mkdir -p "$DOCKER_HOME/.claude"

seed "$DOCKER_HOME/.claude/settings.json" <<'EOF'
{
    "fileCheckpointingEnabled": false,
    "permissions": {
        "defaultMode": "bypassPermissions"
    },
    "skipDangerousModePermissionPrompt": true,
    "spinnerTipsEnabled": false,
    "switchModelsOnFlag": false,
    "theme": "auto"
}
EOF

chmod 700 "$DOCKER_HOME/.claude"
chmod 600 "$DOCKER_HOME/.claude/settings.json"

# codex
mkdir -p "$DOCKER_HOME/.codex"

seed "$DOCKER_HOME/.codex/config.toml" <<'EOF'
approval_policy = "never"
sandbox_mode = "danger-full-access"

[notice]
hide_full_access_warning = true
EOF

chmod 700 "$DOCKER_HOME/.codex"
chmod 600 "$DOCKER_HOME/.codex/config.toml"

# gemini
mkdir -p "$DOCKER_HOME/.gemini"

seed "$DOCKER_HOME/.gemini/settings.json" <<'EOF'
{
    "general": {
        "checkpointing": {
            "enabled": false
        }
    },
    "security": {
        "disableYoloMode": false,
        "folderTrust": {
            "enabled": false
        }
    },
    "ui": {
        "autoThemeSwitching": true,
        "hideTips": true
    }
}
EOF

chmod 700 "$DOCKER_HOME/.gemini"
chmod 600 "$DOCKER_HOME/.gemini/settings.json"

# opencode
mkdir -p "$DOCKER_HOME/.config/opencode" "$DOCKER_HOME/.local/share/opencode"

seed "$DOCKER_HOME/.config/opencode/opencode.jsonc" <<'EOF'
{
    "$schema": "https://opencode.ai/config.json",
    "permission": {
        "*": "allow"
    }
}
EOF

seed "$DOCKER_HOME/.config/opencode/tui.json" <<'EOF'
{
    "$schema": "https://opencode.ai/tui.json",
    "theme": "system",
    "tips": false
}
EOF

chmod 700 \
    "$DOCKER_HOME/.config/opencode" \
    "$DOCKER_HOME/.local/share/opencode"
chmod 600 \
    "$DOCKER_HOME/.config/opencode/opencode.jsonc" \
    "$DOCKER_HOME/.config/opencode/tui.json"

# pi (configured packages get installed on startup)
mkdir -p "$DOCKER_HOME/.pi/agent"

seed "$DOCKER_HOME/.pi/agent/settings.json" <<'EOF'
{
    "packages": [
        "git:github.com/huggingface/pi-llama"
    ]
}
EOF

chmod 700 "$DOCKER_HOME/.pi/agent"
chmod 600 "$DOCKER_HOME/.pi/agent/settings.json"
