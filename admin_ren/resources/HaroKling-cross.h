// Minimal Darwin declarations for cross compilation without Xcode.
// On macOS the same source uses the system SDK and AppKit directly.
#pragma once
#if __arm64__
typedef _Bool BOOL;
#else
typedef signed char BOOL;
#endif
#define YES ((BOOL)1)
#define NO ((BOOL)0)
#define nil ((id)0)
#define NSUTF8StringEncoding 4
typedef struct { double x, y, width, height; } NSRect;
#define NSMakeRect(x,y,w,h) ((NSRect){x,y,w,h})
unsigned char *CC_SHA256(const void *, unsigned int, unsigned char *);
@class NSString, NSNotification, NSException;
extern NSString *NSHomeDirectory(void);
@protocol NSApplicationDelegate @end
@protocol NSWindowDelegate @end
__attribute__((objc_root_class)) @interface NSObject
+ (id)new;
+ (id)alloc;
- (void)release;
- (void)performSelectorOnMainThread:(SEL)sel withObject:(id)o waitUntilDone:(BOOL)wait;
@end
@interface NSString : NSObject
- (id)stringByAppendingPathComponent:(id)s;
- (id)stringByAppendingString:(id)s;
- (BOOL)isEqualToString:(id)s;
- (BOOL)hasPrefix:(id)s;
- (BOOL)containsString:(id)s;
- (id)dataUsingEncoding:(unsigned long)encoding;
- (unsigned long)length;
@end
@interface NSArray : NSObject
+ (id)arrayWithObjects:(const id [])objects count:(unsigned long)n;
- (unsigned long)count;
- (id)objectAtIndex:(unsigned long)i;
@end
@interface NSDictionary : NSObject
+ (id)dictionaryWithObjects:(const id [])objects forKeys:(const id [])keys count:(unsigned long)n;
- (id)objectForKey:(id)key;
@end
@interface NSURL : NSObject
+ (id)fileURLWithPath:(id)path;
- (id)absoluteString;
@end
@interface NSUUID : NSObject
+ (id)UUID;
- (id)UUIDString;
@end
@interface NSFileManager : NSObject
+ (id)defaultManager;
- (BOOL)createDirectoryAtPath:(id)path withIntermediateDirectories:(BOOL)recursive attributes:(id)attrs error:(id *)err;
- (BOOL)isExecutableFileAtPath:(id)path;
- (BOOL)moveItemAtPath:(id)src toPath:(id)dst error:(id *)err;
- (BOOL)removeItemAtPath:(id)path error:(id *)err;
@end
@interface NSBundle : NSObject
+ (id)mainBundle;
- (id)pathForResource:(id)name ofType:(id)type;
@end
@interface NSData : NSObject
+ (id)dataWithContentsOfFile:(id)file;
+ (id)dataWithBytes:(const void *)data length:(unsigned long)n;
- (const void *)bytes;
- (unsigned long)length;
@end
@interface NSJSONSerialization : NSObject
+ (id)JSONObjectWithData:(id)data options:(unsigned long)options error:(id *)err;
@end
@interface NSTask : NSObject
- (void)setExecutableURL:(id)url;
- (void)setArguments:(id)args;
- (void)setStandardOutput:(id)out;
- (void)setStandardInput:(id)in;
- (BOOL)launchAndReturnError:(id *)err;
- (void)waitUntilExit;
- (int)terminationStatus;
@end
@interface NSThread : NSObject
+ (void)detachNewThreadSelector:(SEL)sel toTarget:(id)target withObject:(id)obj;
@end
@interface NSFileHandle : NSObject
- (int)fileDescriptor;
- (void)writeData:(id)data;
@end
@interface NSPipe : NSObject
+ (id)pipe;
- (NSFileHandle *)fileHandleForWriting;
- (NSFileHandle *)fileHandleForReading;
@end
@interface NSApplication : NSObject
+ (id)sharedApplication;
- (BOOL)setActivationPolicy:(long)policy;
- (void)setDelegate:(id)delegate;
- (void)activateIgnoringOtherApps:(BOOL)flag;
- (void)run;
- (id)applicationIconImage;
@end
@interface NSWorkspace : NSObject
+ (id)sharedWorkspace;
- (BOOL)accessibilityDisplayShouldReduceMotion;
@end
@interface NSWindow : NSObject
- (id)initWithContentRect:(NSRect)rect styleMask:(unsigned long)style backing:(unsigned long)backing defer:(BOOL)flag;
- (void)setDelegate:(id)delegate;
- (void)setTitle:(id)title;
- (void)center;
- (id)contentView;
- (void)makeKeyAndOrderFront:(id)sender;
- (BOOL)makeFirstResponder:(id)sender;
- (void)miniaturize:(id)sender;
- (void)close;
@end
@interface NSView : NSObject
- (void)addSubview:(id)child;
- (void)setHidden:(BOOL)flag;
- (void)setFrame:(NSRect)frame;
@end
@interface NSImageView : NSView
+ (id)imageViewWithImage:(id)img;
@end
@interface NSProgressIndicator : NSView
- (void)setIndeterminate:(BOOL)flag;
- (void)startAnimation:(id)sender;
- (void)stopAnimation:(id)sender;
@end
@interface NSTextField : NSView
+ (id)labelWithString:(id)text;
+ (id)wrappingLabelWithString:(id)text;
- (void)setStringValue:(id)text;
- (void)setFont:(id)font;
- (void)setTextColor:(id)color;
@end
@interface NSFont : NSObject
+ (id)boldSystemFontOfSize:(double)size;
+ (id)systemFontOfSize:(double)size;
@end
@interface NSColor : NSObject
+ (id)secondaryLabelColor;
@end
@interface NSButton : NSView
+ (id)buttonWithTitle:(id)title target:(id)target action:(SEL)selector;
- (void)setTitle:(id)title;
- (void)setKeyEquivalent:(id)key;
@end
