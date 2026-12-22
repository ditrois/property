import json
import unittest

from issuer_failure_diagnostics import failure_summary


class Held(RuntimeError):
    pass


class Refused(RuntimeError):
    pass


class DiagnosticsTests(unittest.TestCase):
    def test_messages_arguments_and_locals_never_serialized(self):
        secret = 'example-sensitive-credential-not-a-real-token'
        try:
            raise Refused(secret, {'authorization': secret})
        except Refused as error:
            result = failure_summary(error)
        self.assertNotIn(secret, json.dumps(result))
        self.assertEqual(result['exception_chain'][0]['type'], 'Refused')
        self.assertNotIn('args', json.dumps(result))

    def test_explicit_cause_locations_are_retained(self):
        try:
            try:
                raise Refused('not serialized')
            except Refused as cause:
                raise Held('also not serialized') from cause
        except Held as error:
            result = failure_summary(error)
        self.assertEqual([v['type'] for v in result['exception_chain']], ['Held', 'Refused'])
        self.assertTrue(all(v['frames'] for v in result['exception_chain']))

    def test_suppressed_context_stays_suppressed(self):
        try:
            try:
                raise Refused('sensitive inner detail')
            except Refused:
                raise Held('outer') from None
        except Held as error:
            result = failure_summary(error)
        self.assertEqual(len(result['exception_chain']), 1)

    def test_chain_cycle_is_bounded(self):
        first = Held('one')
        second = Refused('two')
        first.__cause__ = second
        second.__cause__ = first
        result = failure_summary(first)
        self.assertEqual(len(result['exception_chain']), 2)
        self.assertTrue(result['truncated'])

    def test_chain_depth_is_bounded(self):
        root = Held('root')
        current = root
        for _ in range(10):
            current.__cause__ = Refused('never serialized')
            current = current.__cause__
        result = failure_summary(root)
        self.assertEqual(len(result['exception_chain']), 6)
        self.assertTrue(result['truncated'])

    def test_unknown_class_name_is_not_disclosed(self):
        custom = type('PrivateAccountIdentifier', (Exception,), {})
        result = failure_summary(custom('sensitive'))
        self.assertEqual(result['exception_chain'][0]['type'], 'OtherError')

    def test_no_traceback_and_no_error_mutation(self):
        error = Held('original')
        before = (error.args, error.__cause__, error.__context__, error.__traceback__)
        result = failure_summary(error)
        self.assertEqual(result['exception_chain'], [{'type': 'Held', 'frames': []}])
        self.assertEqual(before, (error.args, error.__cause__, error.__context__, error.__traceback__))

    def test_filename_paths_are_not_disclosed(self):
        scope = {'Refused': Refused}
        code = compile('raise Refused("message-not-logged")', '/private/account@example.org/<secret-name>', 'exec')
        try:
            exec(code, scope)
        except Refused as error:
            result = failure_summary(error)
        self.assertNotIn('account@example.org', json.dumps(result))
        self.assertEqual(result['exception_chain'][0]['frames'][-1]['module'], '<other>')


if __name__ == '__main__':
    unittest.main()
