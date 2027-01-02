"""Functions that look alike: the places where one rule may be written twice and drift apart.

Two signals, each finding what the other cannot:

- Same body: each function's body as tokens, with its local names and literal values blanked out, cut into
  overlapping runs of tokens. Two functions sharing most of their runs are the same code with names, values or a
  line or two changed (what jscpd, which compares text, misses). A small function found almost whole inside a
  larger one is a rule written out again inline.
- Same calls: from the code graph (graphify), what each function calls and reads. Two functions that call and read
  nearly the same rarely used things make the same decision, however differently they are written.

Pairs are joined into families and listed, the most alike first, those spread over several files before those in
one. With --check (a step of bin/check) a family across files fails unless look-alikes.toml, next to this file,
lists its functions as meant to look alike and says why; an entry there that no longer matches fails too, so the
list cannot outlive what it excuses. Run through bin/look-alikes.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import math
import tomllib
import subprocess
import sys
from collections import defaultdict
from collections.abc import Iterable
from dataclasses import dataclass, field
from itertools import combinations
from pathlib import Path

import tree_sitter
import tree_sitter_php
import tree_sitter_typescript

ROOT = Path(__file__).resolve().parents[2]
GRAPH = ROOT / "graphify-out" / "graph.json"
MEANT = Path(__file__).resolve().parent / "look-alikes.toml"
SOURCES = ("src", "assets", "companions/orillacart-extensions/src")  # the companions the repository carries (design 81)
RUN = 6  # tokens in one run: shorter runs match by chance
MIN_TOKENS = 40  # smaller bodies are too short to say anything
COMMON_RUN = 25  # a run found in more functions than this is idiom, not a rule
SAME_BODY = 0.6  # share of runs two bodies have in common
DISTINCTIVE_MIN = 30  # common runs left out of both sides, fewer than this in common say nothing
INSIDE = 0.9  # share of a small body found in a larger one
INSIDE_MIN_TOKENS = 80
SAME_CALLS = 0.6  # weighted share of what two functions call and read
SAME_CALLS_MIN = 5
# How far under SAME_CALLS a pair that look-alikes.toml names still counts as excused by its entry. What two functions
# call is weighed by how rare each call is in the whole code, so a pair's share moves a little with every function
# written anywhere: one that sat on the line (0.5999 against 0.6) made its entry "excuse nothing" after a change to
# files that call none of it, and would have made it a finding again after the next. An entry leaves when its pair
# is clearly no longer alike, not when it wavers.
STILL_EXCUSED = 0.1
CALL_RELATIONS = {"calls", "references", "references_constant", "uses_static_prop", "indirect_call"}

PHP = tree_sitter.Parser(tree_sitter.Language(tree_sitter_php.language_php()))
TS = tree_sitter.Parser(tree_sitter.Language(tree_sitter_typescript.language_typescript()))
TSX = tree_sitter.Parser(tree_sitter.Language(tree_sitter_typescript.language_tsx()))
FUNCTIONS = {
    "method_declaration",
    "function_definition",
    "anonymous_function",
    "arrow_function",
    "function_declaration",
    "function_expression",
    "generator_function_declaration",
    "method_definition",
}
LITERALS = {"string", "encapsed_string", "heredoc", "nowdoc", "template_string", "integer", "float", "number"}
SKIPPED = {"comment", "attribute_list", "decorator"}


@dataclass
class Function:
    file: str
    line: int
    end: int
    name: str
    tokens: list[str]
    runs: set[int] = field(default_factory=set)

    @property
    def where(self) -> str:
        return f"{self.file}:{self.line} {self.name}"

    @property
    def key(self) -> str:
        """How look-alikes.toml names it: no line number, so an edit above it does not change it."""
        return f"{self.file}::{self.name}"

    def holds(self, other: Function) -> bool:
        return self.file == other.file and self.line <= other.line and other.end <= self.end


def is_source(path: str) -> bool:
    return (
        path.startswith(tuple(s + "/" for s in SOURCES))
        and "/test" not in path
        and "__tests__" not in path
        and ".test." not in path
    )


def parser_for(path: Path) -> tree_sitter.Parser | None:
    return {".php": PHP, ".ts": TS, ".js": TS, ".tsx": TSX}.get(path.suffix)


def tokens_of(node: tree_sitter.Node) -> list[str]:
    """The body as tokens: local names and literal values blanked, names of what is called or read kept."""
    out: list[str] = []

    def walk(n: tree_sitter.Node) -> None:
        if n.type in SKIPPED:
            return
        if n.type in LITERALS:
            out.append("<" + n.type + ">")
            return
        if n.type == "variable_name":  # PHP: $anything but $this is a local
            out.append("$this" if n.text == b"$this" else "$_")
            return
        if n.type in ("identifier", "shorthand_property_identifier"):  # script: a local, unless it is called
            parent = n.parent
            called = parent is not None and parent.type == "call_expression" and parent.child_by_field_name("function") == n
            out.append(n.text.decode() if called else "_")
            return
        if n.child_count == 0:
            out.append(n.text.decode() if n.is_named else n.type)
            return
        for child in n.children:
            walk(child)

    walk(node)
    return out


def name_of(node: tree_sitter.Node) -> str:
    named = node.child_by_field_name("name")
    if named is not None:
        return named.text.decode()
    parent = node.parent
    if parent is not None and parent.type == "variable_declarator":
        declared = parent.child_by_field_name("name")
        if declared is not None:
            return declared.text.decode()
    while parent is not None:  # a closure is named after the function it is written in
        if parent.type in FUNCTIONS and parent.child_by_field_name("name") is not None:
            return name_of(parent) + "/closure"
        parent = parent.parent
    return "closure"


def functions_in(path: Path) -> list[Function]:
    parser = parser_for(path)
    if parser is None:
        return []
    found: list[Function] = []
    stack = [parser.parse(path.read_bytes()).root_node]
    rel = path.relative_to(ROOT).as_posix()
    while stack:
        node = stack.pop()
        if node.type in FUNCTIONS:
            body = node.child_by_field_name("body")
            if body is not None:
                tokens = tokens_of(body)
                if len(tokens) >= MIN_TOKENS:
                    found.append(Function(rel, node.start_point[0] + 1, node.end_point[0] + 1, name_of(node), tokens))
        stack.extend(node.children)
    return found


def all_functions() -> list[Function]:
    files = subprocess.run(
        ["git", "ls-files", "-co", "--exclude-standard", "--", *SOURCES], cwd=ROOT, capture_output=True, text=True, check=True
    ).stdout.split()
    functions = [f for name in files if is_source(name) and (ROOT / name).is_file() for f in functions_in(ROOT / name)]
    for f in functions:
        f.runs = {
            int.from_bytes(hashlib.blake2b(" ".join(f.tokens[i : i + RUN]).encode(), digest_size=8).digest(), "big")
            for i in range(len(f.tokens) - RUN + 1)
        }
    return functions


def same_bodies(functions: list[Function]) -> dict[tuple[int, int], tuple[float, str]]:
    holders: dict[int, list[int]] = defaultdict(list)
    for i, f in enumerate(functions):
        for run in f.runs:
            holders[run].append(i)
    shared: dict[tuple[int, int], int] = defaultdict(int)
    for ids in holders.values():
        if 1 < len(ids) <= COMMON_RUN:
            for pair in combinations(ids, 2):
                shared[pair] += 1
    # A body's runs without the idioms. Counted against the whole body, two copies made mostly of idioms score low
    # however alike they are: the runs left out of what is shared must be left out of what it is a share of.
    distinctive = [{run for run in f.runs if len(holders[run]) <= COMMON_RUN} for f in functions]
    pairs: dict[tuple[int, int], tuple[float, str]] = {}
    for (a, b), common in shared.items():
        fa, fb = functions[a], functions[b]
        if fa.holds(fb) or fb.holds(fa):
            continue
        alike = common / len(fa.runs | fb.runs)
        small = a if len(fa.runs) <= len(fb.runs) else b
        inside = common / len(functions[small].runs)
        if common >= DISTINCTIVE_MIN:
            alike = max(alike, common / len(distinctive[a] | distinctive[b]))
            inside = max(inside, common / len(distinctive[small]))
        if alike >= SAME_BODY:
            pairs[(a, b)] = (alike, f"same body {alike:.0%}")
        elif inside >= INSIDE and len(functions[small].tokens) >= INSIDE_MIN_TOKENS:
            pairs[(a, b)] = (inside * 0.9, f"{functions[small].name} found {inside:.0%} inside the other")
    return pairs


def same_calls(functions: list[Function], at_least: float = SAME_CALLS) -> dict[tuple[int, int], tuple[float, str]]:
    if not GRAPH.is_file():
        return {}
    graph = json.loads(GRAPH.read_text())
    at: dict[tuple[str, int], int] = {}
    for i, f in enumerate(functions):
        at.setdefault((f.file, f.line), i)
    node_to_function: dict[str, int] = {}
    for node in graph["nodes"]:
        location = node.get("source_location") or ""
        if node.get("_callable_class") or not location.startswith("L"):
            continue
        line = int(location[1:].split("-")[0])
        for near in (line, line - 1, line + 1, line - 2):  # an attribute or a doc line can move the start
            found = at.get((node.get("source_file", ""), near))
            if found is not None:
                node_to_function[node["id"]] = found
                break
    reads: dict[int, set[str]] = defaultdict(set)
    for link in graph["links"]:
        f = node_to_function.get(link["source"])
        if f is not None and link["relation"] in CALL_RELATIONS and link["target"] != link["source"]:
            reads[f].add(link["target"])
    callers: dict[str, list[int]] = defaultdict(list)
    for f, targets in reads.items():
        if len(targets) >= SAME_CALLS_MIN and functions[f].name != "__construct":
            for target in targets:
                callers[target].append(f)
    weight = {t: math.log(len(reads) / len(fs)) for t, fs in callers.items()}
    candidates = {pair for fs in callers.values() if len(fs) <= 60 for pair in combinations(sorted(set(fs)), 2)}
    pairs: dict[tuple[int, int], tuple[float, str]] = {}
    for a, b in candidates:
        if functions[a].holds(functions[b]) or functions[b].holds(functions[a]):
            continue
        both, either = reads[a] & reads[b], reads[a] | reads[b]
        if len(both) < SAME_CALLS_MIN:
            continue
        alike = sum(weight[t] for t in both) / (sum(weight[t] for t in either) or 1)
        if alike >= at_least:
            pairs[(a, b)] = (alike, f"same calls {alike:.0%} ({len(both)} shared)")
    return pairs


def families(pairs: dict[tuple[int, int], list[tuple[float, str]]]) -> list[set[int]]:
    parent: dict[int, int] = {}

    def root(x: int) -> int:
        parent.setdefault(x, x)
        while parent[x] != x:
            parent[x] = parent[parent[x]]
            x = parent[x]
        return x

    for a, b in pairs:
        parent[root(a)] = root(b)
    grouped: dict[int, set[int]] = defaultdict(set)
    for x in parent:
        grouped[root(x)].add(x)
    return list(grouped.values())


def meant() -> list[dict[str, object]]:
    """The groups look-alikes.toml lists as meant to look alike, each with why."""
    if not MEANT.is_file():
        return []
    groups = tomllib.loads(MEANT.read_text()).get("meant", [])
    for number, group in enumerate(groups, 1):
        names = group.get("functions")
        if not isinstance(group.get("why"), str) or not group["why"].strip():
            raise SystemExit(f"{MEANT.name}: entry {number} says no why")
        if not isinstance(names, list) or len(names) < 2 or not all(isinstance(n, str) for n in names):
            raise SystemExit(f"{MEANT.name}: entry {number} names fewer than two functions")
    return groups


def check(
    functions: list[Function],
    pairs: dict[tuple[int, int], list[tuple[float, str]]],
    nearly: Iterable[tuple[int, int]] = (),
) -> int:
    """Fails on a family across files that look-alikes.toml does not excuse, and on an entry that excuses nothing.

    `nearly` are the pairs just under the line (STILL_EXCUSED): they are no finding, and keep their entry.
    """
    groups = meant()
    keys = {f.key for f in functions}
    problems: list[str] = []
    used: set[int] = set()
    for a, b in nearly:
        used.update(i for i, g in enumerate(groups) if functions[a].key in g["functions"] and functions[b].key in g["functions"])
    unexcused: dict[tuple[int, int], list[tuple[float, str]]] = {}
    for (a, b), whys in pairs.items():
        fa, fb = functions[a], functions[b]
        if fa.file == fb.file:
            continue
        excusing = [i for i, g in enumerate(groups) if fa.key in g["functions"] and fb.key in g["functions"]]
        if excusing:
            used.update(excusing)
        else:
            unexcused[(a, b)] = whys
    for number, group in enumerate(groups, 1):
        gone = [name for name in group["functions"] if name not in keys]
        if gone:
            problems.append(f"entry {number} names what is no longer there (or no longer long enough to compare): {', '.join(gone)}")
        elif number - 1 not in used:
            problems.append(f"entry {number} excuses nothing any more ({group['functions'][0]}, …): take it out")
    for family in families(unexcused):
        lines = "\n".join(f"     {functions[f].where}" for f in sorted(family, key=lambda f: (functions[f].file, functions[f].line)))
        why = "; ".join(sorted({w for p, ws in unexcused.items() if p[0] in family for _, w in ws}))
        problems.append(f"the same rule in several files ({why}):\n{lines}")
    if not problems:
        print(f"{len(functions)} functions read: no look-alikes across files but those {MEANT.name} names.")
        return 0
    print("\n\n".join(problems))
    print(
        f"\nGive each rule one owner and call it from both places. Where two are meant to look alike, list them in"
        f" tools/code-graph/{MEANT.name} with why (a [[meant]] entry naming the file::function of each); a copy"
        " waiting for its fix names its PLAN row there, and leaves when it is fixed."
    )
    return 1


def main() -> int:
    ask = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    ask.add_argument("paths", nargs="*", help="only families with a function in these files or folders")
    ask.add_argument("--no-update", action="store_true", help="use the code graph as it is (it is updated first)")
    ask.add_argument("--limit", type=int, default=40, help="families to list (0: all)")
    ask.add_argument("--check", action="store_true", help=f"fail on a family across files that {MEANT.name} does not excuse")
    args = ask.parse_args()

    if not args.no_update:
        graphify = Path(sys.executable).parent / "graphify"
        built = subprocess.run([str(graphify), "update", "."], cwd=ROOT, capture_output=True, text=True)
        if built.returncode != 0:  # its warnings on files it reads only in part are noise; a failure is not
            print(built.stdout + built.stderr, file=sys.stderr)
            return built.returncode

    functions = all_functions()
    pairs: dict[tuple[int, int], list[tuple[float, str]]] = defaultdict(list)
    for found in (same_bodies(functions), same_calls(functions)):
        for pair, why in found.items():
            pairs[pair].append(why)
    if args.check:
        return check(functions, pairs, same_calls(functions, SAME_CALLS - STILL_EXCUSED))

    wanted = tuple(p.rstrip("/") for p in args.paths)
    listed = []
    for family in families(pairs):
        if wanted and not any(functions[f].file == w or functions[f].file.startswith(w + "/") for f in family for w in wanted):
            continue
        inner = {pair: whys for pair, whys in pairs.items() if pair[0] in family}
        best = max(max(score for score, _ in whys) + 0.1 * (len(whys) - 1) for whys in inner.values())
        across = len({functions[f].file for f in family}) > 1
        listed.append((across, best, family, inner))
    # Look-alikes in different files first: siblings in one file are read together, copies in two drift apart.
    listed.sort(key=lambda item: (not item[0], -item[1], -len(item[2])))

    groups = meant()
    shown = listed if args.limit == 0 else listed[: args.limit]
    print(f"{len(functions)} functions read, {len(pairs)} alike pairs in {len(listed)} families; the {len(shown)} most alike:\n")
    section = None
    for number, (across, best, family, inner) in enumerate(shown, 1):
        if across != section:
            section = across
            print("== In different files ==\n" if across else "== Within one file ==\n")
        print(f"{number}. {len(family)} functions, score {best:.2f}")
        for f in sorted(family, key=lambda f: (functions[f].file, functions[f].line)):
            print(f"     {functions[f].where}")
        excused = [g["why"] for g in groups if all(functions[f].key in g["functions"] for f in family)]
        if excused:
            print(f"     meant ({MEANT.name}): {excused[0]}")
        for (a, b), whys in sorted(inner.items(), key=lambda item: -max(s for s, _ in item[1]))[:3]:
            print(f"     · {functions[a].name} ~ {functions[b].name}: {'; '.join(w for _, w in whys)}")
        print()
    return 0


if __name__ == "__main__":
    sys.exit(main())
