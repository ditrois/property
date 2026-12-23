import tempfile
from pathlib import Path
import unittest

import check_workflow_runners as policy


def workflow(triggers, runner="ubuntu-24.04"):
    return "'on':\n" + "".join("  " + name + ":\n" for name in sorted(triggers)) + "jobs:\n  test:\n    runs-on: " + runner + "\n"


def public():
    result = {name: workflow(triggers) for name, triggers in policy.PUBLIC_CI.items()}
    result["private-auction-ingest-implementation.yml"] = workflow({"workflow_call"}, "${{ inputs.local_runner_label }}")
    return result


def private():
    return {name: workflow({"workflow_dispatch"}, "retained-operational-runner") for name in policy.PRIVATE_OPERATIONS}


class WorkflowRunnerPolicyTest(unittest.TestCase):
    def test_public_ci_uses_standard_hosted_linux(self):
        result = policy.validate("public", public())
        self.assertEqual(result["ci_workflows"], 3)
        self.assertEqual(result["ci_jobs"], 3)
        self.assertFalse(result["private_payload_read"])

    def test_all_supported_literal_hosted_labels(self):
        for label in policy.HOSTED_LINUX:
            for value in (label, "'" + label + "'", '"' + label + '"'):
                with self.subTest(value=value):
                    source = public()
                    source["ci.yml"] = workflow({"pull_request", "push"}, value)
                    policy.validate("public", source)

    def test_self_hosted_lists_custom_labels_and_expressions_are_rejected(self):
        for runner in ("[self-hosted, linux, x64]", "self-hosted", "ditrois-ci-ovh", "${{ inputs.runner }}", ""):
            with self.subTest(runner=runner):
                source = public()
                source["ci.yml"] = workflow({"pull_request", "push"}, runner)
                with self.assertRaises(ValueError):
                    policy.validate("public", source)

    def test_every_job_is_checked(self):
        source = public()
        source["ci.yml"] += "  second:\n    runs-on: self-hosted\n"
        with self.assertRaises(ValueError):
            policy.validate("public", source)

    def test_zero_runner_ci_is_rejected(self):
        source = public()
        source["ci.yml"] = "'on':\n  pull_request:\n  push:\njobs: {}\n"
        with self.assertRaises(ValueError):
            policy.validate("public", source)

    def test_repository_secrets_cannot_enter_public_ci(self):
        for text in ("${{ secrets.READ_TOKEN }}", "${{ secrets['READ_TOKEN'] }}", "secrets: inherit"):
            with self.subTest(text=text):
                source = public()
                source["ci.yml"] += "    env:\n      TOKEN: " + text + "\n"
                with self.assertRaises(ValueError):
                    policy.validate("public", source)

    def test_ordinary_read_only_github_token_is_allowed(self):
        source = public()
        source["ci.yml"] += "    env:\n      GH_TOKEN: ${{ github.token }}\n"
        policy.validate("public", source)

    def test_privileged_pr_event_is_rejected(self):
        source = public()
        source["ci.yml"] = workflow({"pull_request_target", "push"})
        with self.assertRaises(ValueError):
            policy.validate("public", source)

    def test_dormant_private_runner_workflow_cannot_return(self):
        source = public()
        source["full-application-ci.yml"] = workflow({"pull_request"}, "self-hosted")
        with self.assertRaises(ValueError):
            policy.validate("public", source)

    def test_new_ci_workflow_requires_an_explicit_role_review(self):
        source = public()
        source["extra-ci.yml"] = workflow({"pull_request"})
        with self.assertRaises(ValueError):
            policy.validate("public", source)

    def test_required_ci_cannot_disappear(self):
        source = public()
        del source["generic-application-ci.yml"]
        with self.assertRaises(ValueError):
            policy.validate("public", source)

    def test_operational_implementation_remains_callable_only(self):
        source = public()
        source["private-auction-ingest-implementation.yml"] = workflow({"workflow_call", "push"})
        with self.assertRaises(ValueError):
            policy.validate("public", source)

    def test_private_repository_retains_operations_but_zero_ci(self):
        result = policy.validate("private", private())
        self.assertEqual(result["ci_workflows"], 0)
        self.assertEqual(result["ci_jobs"], 0)
        self.assertEqual(result["operational_workflows"], 2)

    def test_private_ci_validator_cannot_return(self):
        source = private()
        source["validate-private-runtime.yml"] = workflow({"pull_request", "push"}, "ditrois-ci-ovh")
        with self.assertRaises(ValueError):
            policy.validate("private", source)

    def test_private_operations_cannot_become_pr_ci(self):
        source = private()
        source["monitor-ovh.yml"] = workflow({"pull_request"})
        with self.assertRaises(ValueError):
            policy.validate("private", source)

    def test_missing_or_ambiguous_event_block_is_rejected(self):
        for text in ("jobs: {}\n", "on: [push]\n", "on:\n  push:\n'on':\n  push:\n"):
            with self.subTest(text=text):
                with self.assertRaises(ValueError):
                    policy.events(text)

    def test_disk_inventory_is_checked_without_a_git_checkout(self):
        with tempfile.TemporaryDirectory(prefix="workflow-policy-fixture-") as name:
            root = Path(name)
            folder = root / ".github/workflows"
            folder.mkdir(parents=True)
            for path, text in public().items():
                (folder / path).write_text(text)
            self.assertEqual(policy.inspect(root, "public")["ci_workflows"], 3)
            (folder / "extra.yml").symlink_to(folder / "ci.yml")
            with self.assertRaises(ValueError):
                policy.inspect(root, "public")


if __name__ == "__main__":
    unittest.main()
