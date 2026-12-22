"""Bounded exception locations, never messages, locals, arguments or credentials."""
import re

TYPES = {'Held', 'Refused', 'RuntimeError', 'ValueError', 'TypeError', 'OSError',
    'PermissionError', 'TimeoutExpired', 'TimeoutError', 'ConnectionError', 'HTTPError'}


def failure_summary(error):
    chain = []
    seen = set()
    current = error
    while current is not None and len(chain) < 6 and id(current) not in seen:
        seen.add(id(current))
        frames = []
        trace = current.__traceback__
        while trace is not None:
            code = trace.tb_frame.f_code
            name = code.co_filename.rsplit('/', 1)[-1].rsplit('\\', 1)[-1]
            module = name if re.fullmatch(r'[a-z_]{1,70}\.py', name) else '<other>'
            function = code.co_name if re.fullmatch(r'[a-z_]{1,70}', code.co_name) else '<other>'
            frames.append({'module': module, 'function': function, 'line': trace.tb_lineno})
            trace = trace.tb_next
        kind = type(current).__name__
        chain.append({'type': kind if kind in TYPES else 'OtherError', 'frames': frames[-4:]})
        current = current.__cause__ or (None if current.__suppress_context__ else current.__context__)
    return {'exception_chain': chain, 'truncated': current is not None}
