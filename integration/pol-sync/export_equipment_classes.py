"""Export Equipment Finder class rules from the source revisions used by each shard."""
import argparse
import json
import re
import subprocess
from pathlib import Path


def source(repo, revision, filename):
    text = subprocess.check_output(
        ["git", "-C", repo, "show", f"{revision}:scripts/include/{filename}"]
    ).decode("latin-1")
    return re.sub(r"/\*.*?\*/|//[^\n]*", "", text, flags=re.S)


def function(text, name):
    return re.search(rf"^function {name}\([^\n]*\n(.*?)^endfunction\b", text, re.M | re.S)[1]


def cases(text):
    blocks = re.split(r"^\s*CLASSEID_(\w+)\s*:", text, flags=re.M)
    return dict(zip(blocks[1::2], blocks[2::2]))


def class_rules(repo, revision):
    revision = subprocess.check_output(["git", "-C", repo, "rev-parse", revision], text=True).strip()
    classes = source(repo, revision, "classes.inc")
    itemutil = source(repo, revision, "itemutil.inc")
    skill_ids = {name: int(number) for name, number in re.findall(
        r"^\s*const (SKILLID_\w+)\s*:=\s*(\d+)\s*;", source(repo, revision, "client.inc"), re.M)}
    class_skills = cases(function(classes, "GetClasseSkills"))
    groups = cases(function(classes, "EnumerateRestrictedItemTypesFromClasse"))
    checks = re.split(r"^\s*(?:else)?if\(\s*primary\s*==\s*CLASSEID_(\w+)\s*\)",
                      function(classes, "IsProhibitedByClasse"), flags=re.M)
    checks = dict(zip(checks[1::2], checks[2::2]))
    if set(groups) != set(class_skills) or set(groups) - set(checks) != {"POWERPLAYER"}:
        raise ValueError(f"{revision}: class equipment rules changed")
    exceptions = function(classes, "HaveInvalidSkillEnchantmentForClasse")
    overrides = re.findall(r"classeid\s*==\s*CLASSEID_(\w+)\s*&&\s*skillnum\s*==\s*(SKILLID_\w+)\s*\)\s*ret\s*:=\s*0;", exceptions)
    if len(overrides) != exceptions.count("classeid =="):
        raise ValueError(f"{revision}: unrecognized skill enchantment exception")
    rules = {}
    for name in sorted(groups):
        check = checks.get(name)
        if check is None:
            rules[name.lower()] = {"ids": [], "properties": [], "skills": None}
            continue
        if not all(token in check for token in ("item.graphic in", "item.objtype in", "HaveInvalidSkillEnchantmentForClasse")):
            raise ValueError(f"{revision}: unrecognized equip checks for {name}")
        ids = set()
        for helper in re.findall(r"fract_array\.append\(\s*(\w+)\(\)\s*\)", groups[name]):
            values = re.search(r"return\s*\{([^}]*)\}", function(itemutil, helper))[1]
            ids.update(int(number.strip(), 0) for number in values.split(",") if number.strip())
        names = set(re.findall(r"\bSKILLID_\w+\b", class_skills[name]))
        names.update(skill for classe, skill in overrides if classe == name)
        # Omega 2.5 tests the general-skill exception only for skill zero.
        if "GetGeneralSkills" in exceptions:
            names.update(skill for skill in re.findall(r"\bSKILLID_\w+\b", function(classes, "GetGeneralSkills"))
                         if skill_ids[skill] == 0)
        rules[name.lower()] = {
            "ids": sorted(ids),
            "properties": re.findall(r'GetObjProperty\(\s*item\s*,\s*"([^"]+)"\s*\)', check),
            "skills": sorted(skill_ids[skill] for skill in names),
        }
    return {"revision": revision, "classes": rules}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--omega25", nargs=2, metavar=("REPO", "REVISION"), required=True)
    parser.add_argument("--omega3", nargs=2, metavar=("REPO", "REVISION"), required=True)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    rules = {shard: class_rules(*getattr(args, shard)) for shard in ("omega25", "omega3")}
    args.output.write_text(json.dumps(rules, separators=(",", ":")) + "\n", encoding="utf-8")
