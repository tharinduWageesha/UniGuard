# UniGuard Team Git & GitHub Workflow

## 1. Branch Ownership
Do **not** push directly to `main`. Each member works on their own branch and opens a Pull Request (PR) into `main`:

| Member | GitHub | Branch | Owned Frontend Folder | Shared |
|---|---|---|---|---|
| Member 1 (Tharindu) | `@tharinduWageesha` | `member1-tharindu` | `FrontEnd/Member1/` | `BackEnd/` |
| Member 2 (Amasha) | `@AmashaLakshan` | `member2-amasha` | `FrontEnd/Member 2/` | `BackEnd/` |
| Member 3 (Hasali) | `@Hasali12345` | `member3-hasali` | `FrontEnd/Member3/` | `BackEnd/` |
| Member 4 (Uthum) | `@uthum7` | `member4-uthum` | `FrontEnd/Member 4/` | `BackEnd/` |

## 2. Daily Workflow
```bash
# 1. Switch to your branch and pull the latest changes from main
git checkout <your-branch>
git pull origin main

# 2. Make edits in your Frontend folder and/or BackEnd/

# 3. Stage, commit, and push to YOUR branch
git add -A
git commit -m "Clear description of what you changed"
git push origin <your-branch>

# 4. On GitHub, open a Pull Request: <your-branch> -> main
```

## 3. Rules for Shared `BackEnd/`
1. Always run `git pull origin main` before starting new backend work.
2. Add new API logic inside your own controller/model file whenever possible.
3. In `BackEnd/index.php`, append new routes inside your module's section cleanly to minimize merge conflicts.
4. Keep PRs small and focused so reviews and merges stay fast.
