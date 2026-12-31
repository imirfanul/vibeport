#!/usr/bin/env python3
"""Generate a private change report from two committed trees. Run at repository root."""
import argparse
import hashlib
import json
import subprocess
import sys


def git(*args):
    return subprocess.run(["git", *args], check=True, stdout=subprocess.PIPE).stdout


def commit(ref):
    return git("rev-parse", "--verify", "--end-of-options", ref + "^{commit}").decode().strip()


def changes(base, head, prefix=""):
    if git("rev-parse", "--show-prefix").strip():
        raise ValueError("Run from the repository root.")
    if prefix and (prefix.split("/")[0] not in {"themes", "plugins", "mu-plugins"}
                   or any(p in ("", ".", "..") for p in prefix.split("/"))):
        raise ValueError("Use a wp-content relative component prefix without a trailing slash.")
    base, head = commit(base), commit(head)
    # Treat a rename as deletion + addition, preserving both sides for review.
    records = git("diff", "--raw", "-z", "--no-abbrev", "--no-renames",
                  "--no-ext-diff", "--ignore-submodules=none", base, head, "--").split(b"\0")
    files = []
    for header, raw in zip(records[::2], records[1::2]):
        _, mode, _, blob, status = header.decode().split()
        name = raw.decode("utf-8")
        path = prefix + "/" + name if prefix else name.removeprefix("wp-content/")
        if (len(path.encode()) > 512 or "\\" in path or any(ord(c) < 32 or ord(c) == 127 for c in path)
                or any(p in ("", ".", "..") for p in path.split("/"))):
            raise ValueError("Unsupported path. Review the diff manually.")
        if len(files) >= 200:
            raise ValueError("More than 200 changes. Review smaller commit ranges.")
        digest = None
        if (mode in ("100644", "100755") and path.lower().endswith(".php")
                and int(git("cat-file", "-s", blob)) <= 524288):
            digest = hashlib.sha256(git("cat-file", "blob", blob)).hexdigest()
        files.append(dict(path=path, change=status, hash=digest))
    if not files:
        raise ValueError("No committed changes in this range.")
    return dict(schema="vibeport-git-1", base=base, head=head, files=files)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("base")
    parser.add_argument("head", nargs="?", default="HEAD")
    parser.add_argument("--prefix", default="", help="Example for a theme repository: themes/my-theme")
    args = parser.parse_args()
    try:
        print(json.dumps(changes(args.base, args.head, args.prefix), ensure_ascii=False))
    except (ValueError, OSError, subprocess.CalledProcessError) as error:
        sys.exit("Cannot prepare Git report: " + str(error))
