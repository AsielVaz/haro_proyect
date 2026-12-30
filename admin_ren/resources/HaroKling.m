// Haro Kling for macOS 13+. AppKit owns window lifetime and URL events.
#ifdef CROSS
#import "HaroKling-cross.h"
#else
#import <Cocoa/Cocoa.h>
#import <CommonCrypto/CommonDigest.h>
#endif
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

#if __arm64__
#define DIST @"node-v24.24.0-darwin-arm64"
#define CHECKSUM "a729e07b7a04780eaf657544ab0a6d6c25a64a06f835cbc4caf50d9fe4126e14"
#else
#define DIST @"node-v24.24.0-darwin-x64"
#define CHECKSUM "584e8ea7a28ae61bd74d550c23883026b6febf7c0def35588a0ff62128875272"
#endif

static NSString *home(void) {
    return [NSHomeDirectory() stringByAppendingPathComponent:@".haro-kling"];
}
static NSString *nodePath(void) {
    return [home() stringByAppendingPathComponent:DIST @"/bin/node"];
}
static BOOL invoke(NSString *executable, NSArray *arguments) {
    NSTask *task = [NSTask new];
    [task setExecutableURL:[NSURL fileURLWithPath:executable]];
    [task setArguments:arguments];
    if (![task launchAndReturnError:NULL]) return NO;
    [task waitUntilExit];
    return [task terminationStatus] == 0;
}
static BOOL prepareNode(void) {
    NSFileManager *fm = [NSFileManager defaultManager];
    if ([fm isExecutableFileAtPath:nodePath()]) return YES;
    if (![fm createDirectoryAtPath:home() withIntermediateDirectories:YES attributes:nil error:NULL]) return NO;
    NSString *dir = [home() stringByAppendingPathComponent:[[NSUUID UUID] UUIDString]];
    if (![fm createDirectoryAtPath:dir withIntermediateDirectories:NO attributes:nil error:NULL]) return NO;
    NSString *file = [dir stringByAppendingPathComponent:@"node.tar.gz"];
    BOOL ready = NO;
    @try {
        if (!invoke(@"/usr/bin/curl", @[@"-q", @"--fail", @"--silent", @"--proto", @"=https",
            @"--max-time", @"240", @"-o", file, @"https://nodejs.org/dist/v24.24.0/" DIST @".tar.gz"])) return NO;
        NSData *data = [NSData dataWithContentsOfFile:file];
        if (!data || [data length] > 150000000) return NO;
        unsigned char hash[32];
        char hex[65];
        CC_SHA256([data bytes], (unsigned int)[data length], hash);
        for (int i = 0; i < 32; i++) snprintf(hex + 2*i, 3, "%02x", hash[i]);
        if (strcmp(hex, CHECKSUM)) return NO;
        if (!invoke(@"/usr/bin/tar", @[@"-xzf", file, @"-C", dir, DIST @"/bin/node"])) return NO;
        ready = [fm moveItemAtPath:[dir stringByAppendingPathComponent:DIST]
                            toPath:[home() stringByAppendingPathComponent:DIST] error:NULL];
    } @finally {
        [fm removeItemAtPath:dir error:NULL];
    }
    return ready && [fm isExecutableFileAtPath:nodePath()];
}

enum Stage { Install, Busy, Ask, Finished };
@interface HaroDelegate : NSObject <NSApplicationDelegate, NSWindowDelegate> {
    NSWindow *window;
    NSTextField *heading, *detail;
    NSButton *action, *cancel;
    NSProgressIndicator *loader;
    NSFileHandle *input;
    enum Stage stage;
}
@end

@implementation HaroDelegate
- (void)display:(NSDictionary *)notice {
    NSString *kind = [notice objectForKey:@"kind"];
    stage = [kind isEqualToString:@"busy"] ? Busy : [kind isEqualToString:@"ask"] ? Ask :
            [kind isEqualToString:@"install"] ? Install : Finished;
    [heading setStringValue:[notice objectForKey:@"title"]];
    [detail setStringValue:[notice objectForKey:@"detail"]];
    [action setTitle:stage == Busy ? @"Minimizar" : stage == Finished ? @"Cerrar" : [notice objectForKey:@"button"]];
    [cancel setHidden:stage != Ask && stage != Install];
    BOOL animate = stage == Busy && ![[NSWorkspace sharedWorkspace] accessibilityDisplayShouldReduceMotion];
    [loader setHidden:!animate];
    if (animate) [loader startAnimation:self];
    else [loader stopAnimation:self];
    if (stage != Busy) {
        [window makeKeyAndOrderFront:self];
        [window makeFirstResponder:stage == Ask ? cancel : action];
    }
}

- (void)applicationWillFinishLaunching:(NSNotification *)event {
    window = [[NSWindow alloc] initWithContentRect:NSMakeRect(0,0,468,251)
              styleMask:7 backing:2 defer:NO];
    [window setDelegate:self];
    [window setTitle:@"Haro Kling"];
    [window center];
    NSView *view = [window contentView];
    NSImageView *mark = [NSImageView imageViewWithImage:[[NSApplication sharedApplication] applicationIconImage]];
    [mark setFrame:NSMakeRect(23,181,51,51)];
    [view addSubview:mark];
    NSTextField *brand = [NSTextField labelWithString:@"Haro Kling"];
    [brand setFont:[NSFont boldSystemFontOfSize:17]];
    [brand setFrame:NSMakeRect(82,204,350,25)];
    [view addSubview:brand];
    NSTextField *publisher = [NSTextField labelWithString:@"efficientdata.llc"];
    [publisher setFont:[NSFont systemFontOfSize:13]];
    [publisher setTextColor:[NSColor secondaryLabelColor]];
    [publisher setFrame:NSMakeRect(82,184,350,21)];
    [view addSubview:publisher];
    heading = [NSTextField labelWithString:@""];
    [heading setFont:[NSFont boldSystemFontOfSize:21]];
    [heading setFrame:NSMakeRect(26,141,416,31)];
    [view addSubview:heading];
    detail = [NSTextField wrappingLabelWithString:@""];
    [detail setFont:[NSFont systemFontOfSize:14]];
    [detail setTextColor:[NSColor secondaryLabelColor]];
    [detail setFrame:NSMakeRect(26,78,416,60)];
    [view addSubview:detail];
    loader = [NSProgressIndicator new];
    [loader setFrame:NSMakeRect(28,66,412,14)];
    [loader setIndeterminate:YES];
    [view addSubview:loader];
    action = [NSButton buttonWithTitle:@"Instalar" target:self action:@selector(click:)];
    cancel = [NSButton buttonWithTitle:@"Cancelar" target:self action:@selector(click:)];
    [action setFrame:NSMakeRect(282,16,164,36)];
    [cancel setFrame:NSMakeRect(157,16,119,36)];
    [cancel setKeyEquivalent:@"\033"];
    [view addSubview:action];
    [view addSubview:cancel];
    [self display:@{@"kind":@"install", @"title":@"Instalar en este equipo", @"button":@"Instalar",
        @"detail":@"Para crear y recortar videos desde Haro, instalaremos Node.js, Kling CLI y FFmpeg solo para tu usuario."}];
}

- (void)send:(NSDictionary *)notice {
    [self performSelectorOnMainThread:@selector(display:) withObject:notice waitUntilDone:YES];
}

- (BOOL)run:(NSString *)uri {
    if (!uri && !prepareNode()) return NO;
    NSString *script = [[NSBundle mainBundle] pathForResource:@"haro-kling" ofType:@"cjs"];
    if (!script) return NO;
    NSTask *task = [NSTask new];
    NSPipe *out = [NSPipe pipe], *in = [NSPipe pipe];
    [task setExecutableURL:[NSURL fileURLWithPath:nodePath()]];
    [task setArguments:@[script, uri ? @"escritorio" : @"preparar"]];
    [task setStandardOutput:out];
    [task setStandardInput:in];
    if (![task launchAndReturnError:NULL]) return NO;
    input = [in fileHandleForWriting];
    if (uri) [input writeData:[[uri stringByAppendingString:@"\n"] dataUsingEncoding:NSUTF8StringEncoding]];
    FILE *stream = fdopen(dup([[out fileHandleForReading] fileDescriptor]), "r");
    if (!stream) return NO;
    char *line = NULL;
    size_t cap = 0;
    ssize_t length;
    NSDictionary *last = nil;
    while ((length = getline(&line, &cap, stream)) > 0) {
        NSData *data = [NSData dataWithBytes:line length:length];
        last = [NSJSONSerialization JSONObjectWithData:data options:0 error:NULL];
        if (!last) break;
        NSString *kind = [last objectForKey:@"kind"];
        if ([kind isEqualToString:@"ask"] || [kind isEqualToString:@"busy"]) [self send:last];
    }
    free(line);
    fclose(stream);
    [task waitUntilExit];
    input = nil;
    [task release];
    NSString *kind = [last objectForKey:@"kind"];
    if (![kind isEqualToString:@"done"] && ![kind isEqualToString:@"error"] && ![kind isEqualToString:@"cancel"]) return NO;
    [self send:last];
    return YES;
}

- (void)work:(NSString *)uri {
    @autoreleasepool {
        @try {
            if ([self run:uri]) return;
        } @catch (NSException *error) {}
        [self send:@{@"kind":@"error", @"title":@"No se pudo continuar",
            @"detail":@"Revisa tu conexión. Abre Haro Kling desde Aplicaciones para instalar o reparar el conector."}];
    }
}

- (void)begin:(NSString *)uri {
    [self display:@{@"kind":@"busy", @"title":uri ? @"Abriendo Haro Kling" : @"Preparando Node.js",
        @"detail":uri ? @"Espera un momento…" : @"Preparando el entorno privado de Haro en esta computadora."}];
    [NSThread detachNewThreadSelector:@selector(work:) toTarget:self withObject:uri];
}

- (void)click:(id)sender {
    if (stage == Busy) [window miniaturize:self];
    else if (stage == Install && sender == action) [self begin:nil];
    else if (stage == Ask) {
        [self display:@{@"kind":@"busy", @"title":sender == action ? @"Continuando" : @"Cancelando",
                        @"detail":@"Espera un momento…"}];
        @try {
            [input writeData:[(sender == action ? @"yes\n" : @"no\n") dataUsingEncoding:NSUTF8StringEncoding]];
        } @catch (NSException *error) {
            [self display:@{@"kind":@"error", @"title":@"Conexión interrumpida", @"detail":@"Vuelve a abrir el pedido en Haro."}];
        }
    } else [window close];
}

- (void)application:(NSApplication *)app openURLs:(NSArray *)urls {
    [window makeKeyAndOrderFront:nil];
    if (stage == Ask || stage == Busy || [urls count] != 1) return;
    NSString *uri = [[urls objectAtIndex:0] absoluteString];
    if (![uri hasPrefix:@"harokling://video/"] || [uri length] > 180 ||
        [uri containsString:@"\n"] || [uri containsString:@"\r"]) return;
    [self begin:uri];
}
- (BOOL)windowShouldClose:(id)sender {
    if (stage == Busy || stage == Ask) { [self click:cancel]; return NO; }
    return YES;
}
- (BOOL)applicationShouldTerminateAfterLastWindowClosed:(NSApplication *)app { return YES; }
@end

int main(void) {
    @autoreleasepool {
        NSApplication *app = [NSApplication sharedApplication];
        HaroDelegate *delegate = [HaroDelegate new];
        [app setActivationPolicy:0];
        [app setDelegate:delegate];
        [app activateIgnoringOtherApps:YES];
        [app run];
    }
    return 0;
}
