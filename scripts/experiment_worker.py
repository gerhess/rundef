#!/usr/bin/python3
"""Private JSON worker. Kernel confinement precedes every byte of candidate execution."""
import ctypes
import errno
import json
import math
import os
import platform
import resource
import sys

MAX_REQUEST = 65536


def confine(memory_mb, cpu_seconds):
    if platform.machine() != 'x86_64' or os.geteuid() == 0:
        raise RuntimeError('Unsupported execution identity or architecture')
    with open('/proc/self/status', encoding='ascii') as status:
        caps = {line.split(':', 1)[0]: line.split(':', 1)[1].strip() for line in status if line.startswith(('CapEff:', 'CapPrm:', 'CapAmb:'))}
    if any(int(value, 16) for value in caps.values()):
        raise RuntimeError('Privileged process not admitted')
    # Never leave the PHP/database/HTTP descriptors available to candidate code.
    os.closerange(3, 1048576)
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
    resource.setrlimit(resource.RLIMIT_AS, (memory_mb * 1048576,) * 2)
    resource.setrlimit(resource.RLIMIT_CPU, (cpu_seconds, cpu_seconds + 1))
    resource.setrlimit(resource.RLIMIT_FSIZE, (0, 0))
    resource.setrlimit(resource.RLIMIT_NOFILE, (32, 32))
    resource.setrlimit(resource.RLIMIT_NPROC, (0, 0))
    libc = ctypes.CDLL(None, use_errno=True)
    if libc.prctl(38, 1, 0, 0, 0) != 0:  # PR_SET_NO_NEW_PRIVS
        raise RuntimeError('NoNewPrivs unavailable')
    abi = libc.syscall(444, 0, 0, 1)
    if abi < 3:
        raise RuntimeError('Landlock ABI >= 3 required')

    class Ruleset(ctypes.Structure):
        _fields_ = [('handled_access_fs', ctypes.c_uint64)]

    class PathBeneath(ctypes.Structure):
        _pack_ = 1
        _fields_ = [('allowed_access', ctypes.c_uint64), ('parent_fd', ctypes.c_int32)]

    # Handle all filesystem rights through TRUNCATE; grant read only to Python/libs.
    rules = Ruleset((1 << 15) - 1)
    rules_fd = libc.syscall(444, ctypes.byref(rules), ctypes.sizeof(rules), 0)
    if rules_fd < 0:
        raise RuntimeError('Landlock ruleset unavailable')
    try:
        for path in ['/usr/lib/python3.12', '/usr/lib/x86_64-linux-gnu']:
            fd = os.open(path, os.O_PATH | os.O_CLOEXEC)
            try:
                rule = PathBeneath((1 << 2) | (1 << 3), fd)  # READ_FILE | READ_DIR
                if libc.syscall(445, rules_fd, 1, ctypes.byref(rule), 0) != 0:
                    raise RuntimeError('Landlock path rule failed')
            finally:
                os.close(fd)
        if libc.syscall(446, rules_fd, 0) != 0:
            raise RuntimeError('Landlock restrict failed')
    finally:
        os.close(rules_fd)

    sec = ctypes.CDLL('libseccomp.so.2')
    sec.seccomp_init.argtypes = [ctypes.c_uint32]
    sec.seccomp_init.restype = ctypes.c_void_p
    sec.seccomp_syscall_resolve_name.argtypes = [ctypes.c_char_p]
    sec.seccomp_syscall_resolve_name.restype = ctypes.c_int
    sec.seccomp_rule_add.argtypes = [ctypes.c_void_p, ctypes.c_uint32, ctypes.c_int, ctypes.c_uint]
    sec.seccomp_load.argtypes = [ctypes.c_void_p]
    sec.seccomp_release.argtypes = [ctypes.c_void_p]
    ctx = sec.seccomp_init(0x00050000 | errno.EPERM)  # deny every syscall not listed below
    if not ctx:
        raise RuntimeError('Seccomp unavailable')
    allowed = '''read write readv writev close fstat newfstatat statx lseek pread64
        getdents64 openat openat2 readlink readlinkat access faccessat faccessat2
        mmap mprotect munmap mremap brk madvise getrandom futex
        clock_gettime clock_nanosleep nanosleep gettimeofday time sched_yield
        rt_sigaction rt_sigprocmask rt_sigreturn sigaltstack
        getpid getppid gettid getuid getgid geteuid getegid getcwd getrusage
        fcntl dup dup2 dup3 poll ppoll select pselect6 exit exit_group'''.split()
    try:
        for name in allowed:
            number = sec.seccomp_syscall_resolve_name(name.encode('ascii'))
            if number >= 0 and sec.seccomp_rule_add(ctx, 0x7fff0000, number, 0) != 0:
                raise RuntimeError('Seccomp rule failed')
        if sec.seccomp_load(ctx) != 0:
            raise RuntimeError('Seccomp load failed')
    finally:
        sec.seccomp_release(ctx)
    return {'landlock_abi': abi, 'seccomp': True, 'filesystem': 'stdlib-read-only',
            'network': False, 'subprocesses': False, 'inherited_fds': 'stdio-only'}


def main():
    # Ignore inherited environment, site packages and working directory (also use -I -S -B).
    os.environ.clear()
    raw = sys.stdin.buffer.read(MAX_REQUEST + 1)
    if len(raw) > MAX_REQUEST:
        raise ValueError('Request limit')
    payload = json.loads(raw)
    if set(payload) != {'code', 'input', 'memory_mb', 'cpu_seconds'}:
        raise ValueError('Request fields')
    if not isinstance(payload['code'], str) or len(payload['code'].encode()) > 16384:
        raise ValueError('Code limit')
    if type(payload['memory_mb']) is not int or not 64 <= payload['memory_mb'] <= 256:
        raise ValueError('Memory limit')
    if type(payload['cpu_seconds']) is not int or not 1 <= payload['cpu_seconds'] <= 2:
        raise ValueError('CPU limit')
    try:
        isolation = confine(payload['memory_mb'], payload['cpu_seconds'])
    except Exception:
        print(json.dumps({'status': 'SANDBOX_UNAVAILABLE'}))
        return 78
    try:
        namespace = {'__name__': '__experiment__'}
        exec(compile(payload['code'], '<approved-experiment>', 'exec'), namespace)
        result = namespace['run'](payload['input'])
        # Outputs are untrusted evidence, never a statement that a hypothesis is true.
        print(json.dumps({'status': 'COMPLETED', 'output': result, 'sandbox': isolation}, allow_nan=False))
        return 0
    except BaseException:
        print(json.dumps({'status': 'EXECUTION_FAILED'}))
        return 70


if __name__ == '__main__':
    try:
        sys.exit(main())
    except Exception:
        print('{"status":"INVALID_REQUEST"}')
        sys.exit(64)
