"""Build Haro Kling from the repository. Python 3.11+, Pillow, Windows .NET Framework 4.8.
For a universal Mac build set ZIG (0.14.1) and RCODESIGN (0.29.0) or use Xcode on macOS.
Set HARO_SIGNING_THUMBPRINT to the Windows code signing certificate's thumbprint and
SIGNTOOL_EXE if SignTool is not on PATH. Use APPLE_IDENTITY on macOS. Cross builds
use an ad-hoc app signature and a separate publisher signature over the entire ZIP.
"""
import os
import plistlib
import struct
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path
from shutil import copyfile

from PIL import Image

root = Path(__file__).resolve().parent
connector = root / 'js/haro-kling.cjs'
logo = root / 'efficientdata.png'


def run(*args):
    subprocess.run(args, check=True)


def sign_windows(file, *options):
    run(os.environ.get('SIGNTOOL_EXE', 'signtool.exe'), 'sign', '/fd', 'SHA256', '/s', 'My',
        '/sha1', os.environ['HARO_SIGNING_THUMBPRINT'], *options, file)


def icon():
    # ICO and ICNS require square frames. Keep the full logo and its aspect ratio.
    with Image.open(logo) as source:
        side = max(source.size)
        canvas = Image.new('RGBA', (side, side))
        canvas.paste(source, ((side - source.width) // 2, (side - source.height) // 2))
        return canvas


def windows(temp, preview=False):
    fx = Path(os.environ['WINDIR']) / 'Microsoft.NET/Framework64/v4.0.30319'
    ico = temp / 'HaroKling.ico'
    icon().save(ico)
    output = temp / 'HaroKling-Setup.exe'
    opts = []
    if preview:
        opts = ['/define:PREVIEW']
        output = temp / 'preview.exe'
    run(fx / 'csc.exe', '/nologo', '/target:winexe', '/optimize+', '/codepage:65001',
        *(f'/r:{fx}/WPF/{dll}.dll' for dll in ('WindowsBase', 'PresentationCore', 'PresentationFramework')),
        '/r:System.Xaml.dll', '/r:System.Web.Extensions.dll', f'/resource:{connector},connector',
        f'/resource:{logo},publisher.png', f'/win32icon:{ico}', *opts, f'/out:{output}', root / 'HaroKling.cs')
    if preview:
        target = Path(sys.argv[2]).resolve()
        target.mkdir(parents=True, exist_ok=True)
        run(output, '--render', target)
    else:
        sign_windows(output, '/d', 'Haro Kling')
        copyfile(output, root / output.name)


def darwin_libraries(tmp):
    # ld64 binds each symbol to the same library as on a Mac. No runtime shims.
    libs = {
        'Foundation': ('/System/Library/Frameworks/Foundation.framework/Versions/C/Foundation',
                       'NSObject NSArray NSDictionary NSUUID NSURL NSData NSJSONSerialization '
                       'NSTask NSBundle NSFileManager NSThread NSPipe NSException',
                       '_NSHomeDirectory ___CFConstantStringClassReference'),
        'AppKit': ('/System/Library/Frameworks/AppKit.framework/Versions/C/AppKit',
                   'NSApplication NSWindow NSImageView NSProgressIndicator NSButton NSFont '
                   'NSColor NSTextField NSWorkspace', ''),
        'objc': ('/usr/lib/libobjc.A.dylib', '',
                 '_objc_msgSend _objc_autoreleasePoolPush _objc_autoreleasePoolPop __objc_empty_cache '
                 '_objc_begin_catch _objc_end_catch _objc_exception_rethrow _objc_exception_throw '
                 '___objc_personality_v0 _objc_alloc _objc_alloc_init _objc_opt_new _objc_opt_class '
                 '_objc_ehtype_vtable _objc_release _objc_terminate'),
    }
    targets = '[ x86_64-macos, arm64-macos ]'
    for name, (path, classes, symbols) in libs.items():
        lines = ['--- !tapi-tbd', 'tbd-version: 4', f'targets: {targets}', f"install-name: '{path}'",
                 'exports:', f'  - targets: {targets}']
        for key, items in [('objc-classes', classes), ('symbols', symbols)]:
            if items:
                lines.append(f'    {key}: [ {", ".join(items.split())} ]')
        (tmp / f'lib{name}.tbd').write_text('\n'.join(lines + ['...', '']), newline='\n')


def mac_executable(temp, binary):
    source = root / 'HaroKling.m'
    common = ['-O2', '-fobjc-exceptions', '-fexceptions', '-fno-objc-arc']
    if sys.platform == 'darwin':
        run('xcrun', 'clang', '-arch', 'arm64', '-arch', 'x86_64', '-mmacosx-version-min=13.0',
            *common, '-framework', 'Cocoa', source, '-o', binary)
        return
    darwin_libraries(temp)
    # Universal Mach-O. Each slice starts at a 16 KiB boundary.
    fat = bytearray(struct.pack('>II', 0xcafebabe, 2) + bytes(40))
    for index, (arch, cpu, subtype) in enumerate([('x86_64', 0x1000007, 3), ('aarch64', 0x100000c, 0)]):
        target = temp / arch
        run(os.environ.get('ZIG', 'zig'), 'cc', '-target', arch + '-macos.13.0', '-DCROSS', *common,
            '-L' + str(temp), '-lAppKit', '-lFoundation', '-lobjc', '-Wl,-headerpad,0x800',
            '-s', source, '-o', target)
        part = target.read_bytes()
        assert struct.unpack_from('<II', part, 0) == (0xfeedfacf, cpu)
        fat += bytes(-len(fat) % 16384)
        struct.pack_into('>IIIII', fat, 8 + 20*index, cpu, subtype, len(fat), len(part), 14)
        fat += part
    binary.write_bytes(fat)


def verify_adhoc(binary):
    import hashlib
    data = binary.read_bytes()
    assert struct.unpack_from('>II', data) == (0xcafebabe, 2)
    for i in range(2):
        cpu, _, start, size, _ = struct.unpack_from('>IIIII', data, 8 + i * 20)
        part = data[start:start + size]
        assert struct.unpack_from('<II', part) == (0xfeedfacf, cpu)
        pos = 32
        for _ in range(struct.unpack_from('<I', part, 16)[0]):
            cmd, length = struct.unpack_from('<II', part, pos)
            if cmd == 0x1d:  # LC_CODE_SIGNATURE
                signature = struct.unpack_from('<I', part, pos + 8)[0]
                break
            pos += length
        else:
            raise ValueError('Missing Mach-O signature')
        assert struct.unpack_from('>I', part, signature)[0] == 0xfade0cc0
        slot, offset = struct.unpack_from('>II', part, signature + 12)
        cd = part[signature + offset:]
        assert slot == 0 and struct.unpack_from('>I', cd)[0] == 0xfade0c02
        flags, hashes, _, special, count, limit = struct.unpack_from('>6I', cd, 12)
        width, algorithm, _, power = cd[36:40]
        assert flags & 2 and limit == signature and algorithm == 2 and width == 32
        assert count == (limit + (1 << power) - 1) >> power
        for page in range(count):
            raw = part[page << power:min(limit, (page+1) << power)]
            start_hash = hashes + page*width
            assert hashlib.sha256(raw).digest() == cd[start_hash:start_hash + width]
        for slot, file in ((1, 'Info.plist'), (3, '_CodeSignature/CodeResources')):
            start_hash = hashes - slot*width
            raw = (binary.parent.parent / file).read_bytes()
            assert special >= slot and hashlib.sha256(raw).digest() == cd[start_hash:start_hash + width]


def mac(temp):
    app = temp / 'Haro Kling.app'
    contents = app / 'Contents'
    resources = contents / 'Resources'
    binary = contents / 'MacOS/HaroKling'
    resources.mkdir(parents=True)
    binary.parent.mkdir()
    copyfile(connector, resources / 'haro-kling.cjs')
    icon().save(resources / 'HaroKling.icns')
    info = dict(CFBundleDisplayName='Haro Kling', CFBundleName='Haro Kling',
                CFBundleIdentifier='mx.seminuevosharo.haro-kling', CFBundleExecutable='HaroKling',
                CFBundlePackageType='APPL', CFBundleShortVersionString='1.2', CFBundleVersion='3',
                CFBundleGetInfoString='Haro Kling 1.2 · efficientdata.llc',
                CFBundleIconFile='HaroKling.icns', CFBundleDevelopmentRegion='es', LSMinimumSystemVersion='13.0',
                NSHighResolutionCapable=True, CFBundleURLTypes=[dict(CFBundleURLName='Haro Kling',
                CFBundleTypeRole='Viewer', CFBundleURLSchemes=['harokling'])])
    (contents / 'Info.plist').write_bytes(plistlib.dumps(info))
    mac_executable(temp, binary)
    binary.chmod(0o755)
    if sys.platform == 'darwin':
        run('codesign', '--force', '--sign', os.environ['APPLE_IDENTITY'], '--options', 'runtime', '--timestamp', app)
        run('codesign', '--verify', '--strict', app)
    else:
        tool = os.environ.get('RCODESIGN', 'rcodesign')
        run(tool, 'sign', app)
        verify_adhoc(binary)
    output = temp / 'HaroKling-macOS.zip'
    with zipfile.ZipFile(output, 'w') as archive:
        for file in sorted(app.rglob('*')):
            if file.is_file():
                entry = zipfile.ZipInfo(file.relative_to(temp).as_posix())
                entry.create_system = 3
                entry.external_attr = (0o100755 if file == binary else 0o100644) << 16
                archive.writestr(entry, file.read_bytes(), compress_type=zipfile.ZIP_DEFLATED)
    signature = root / (output.name + '.p7s')
    if sys.platform == 'win32':
        sign_windows(output, '/p7', temp, '/p7co', '1.2.840.113549.1.7.1', '/p7ce', 'Pkcs7DetachedSignedData')
        copyfile(temp / (output.name + '.p7'), signature)
    else:
        signature.unlink(missing_ok=True)
    copyfile(output, root / output.name)


if __name__ == '__main__':
    target = sys.argv[1] if len(sys.argv) > 1 else 'all'
    with tempfile.TemporaryDirectory(prefix='haro-build-') as directory:
        tmp = Path(directory)
        if target in ('all', 'windows', 'preview'):
            windows(tmp, target == 'preview')
        if target in ('all', 'mac'):
            mac(tmp)
