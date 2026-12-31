# 🧠 Skills

Instructions for AI assistants. An assistant that reads them can do recurring work for this project without long explanations.

| Skill | What it is for |
|----|----|
| [pack-suitefish-software](./pack-suitefish-software/SKILL.md) | Packs Windows software as a module for the Suitefish store: what a module looks like, how user data survives updates, a template, and scripts that check, pack and test it. |

**Claude Code:** copy the folder `pack-suitefish-software` to `.claude/skills/` of your project, or to `.claude/skills/` in your user folder to have it everywhere. Then ask, for example: "Pack the program in the folder dist for Suitefish."

**Other assistants:** tell them to read `_skill/pack-suitefish-software/SKILL.md` and to follow it.

**Without an assistant:** the scripts work on their own, with Python 3.8 or newer.

```bash
python _skill/pack-suitefish-software/scripts/pack.py <module folder>
```

🐟 Bugfish
