"""The score of look_alikes.py: copies are found however much of them is idiom, and idiom alone is no copy.

bin/look-alikes --test
"""

from __future__ import annotations

import contextlib
import io
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import look_alikes  # noqa: E402
from look_alikes import COMMON_RUN, DISTINCTIVE_MIN, Function, same_bodies  # noqa: E402


def function(name: str, runs: set[int]) -> Function:
    return Function(f"src/{name}.php", 1, 9, name, ["token"] * 200, runs)


class SameBodies(unittest.TestCase):
    idiom = set(range(1000, 1100))

    def pairs(self, own: set[int], other: set[int]) -> dict[tuple[int, int], tuple[float, str]]:
        """Two bodies that share an idiom with more functions than a rule is found in."""
        crowd = [function(f"Crowd{i}", self.idiom | {5000 + i}) for i in range(COMMON_RUN)]
        return same_bodies([function("A", self.idiom | own), function("B", self.idiom | other), *crowd])

    def test_a_copy_made_mostly_of_idiom_is_found(self) -> None:
        own = set(range(DISTINCTIVE_MIN))
        self.assertEqual({(0, 1): (1.0, "same body 100%")}, self.pairs(own, own))

    def test_idiom_and_a_few_runs_are_no_copy(self) -> None:
        few = set(range(DISTINCTIVE_MIN - 1))
        self.assertEqual({}, self.pairs(few, few))

    def test_bodies_that_differ_past_the_idiom_are_no_copy(self) -> None:
        self.assertEqual({}, self.pairs(set(range(60)), set(range(30, 90))))


class EntriesThatExcuse(unittest.TestCase):
    """An entry of look-alikes.toml leaves when its pair is clearly no longer alike, not when it wavers on the line."""

    def check(self, nearly: list[tuple[int, int]]) -> int:
        functions = [function("A", {1}), function("B", {2})]
        was = look_alikes.meant
        look_alikes.meant = lambda: [{"why": "meant", "functions": ["src/A.php::A", "src/B.php::B"]}]
        try:
            with contextlib.redirect_stdout(io.StringIO()):
                return look_alikes.check(functions, {}, nearly)
        finally:
            look_alikes.meant = was

    def test_a_pair_just_under_the_line_keeps_its_entry(self) -> None:
        self.assertEqual(0, self.check([(0, 1)]))

    def test_a_pair_no_longer_alike_loses_its_entry(self) -> None:
        self.assertEqual(1, self.check([]))


if __name__ == "__main__":
    unittest.main()
