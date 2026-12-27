/** The editor puts a backslash before some characters. Inside a {name} there are none: "{report\_list}" is {report_list}. */
export function tidyNames(markdown: string): string {
    return markdown.replace(/\\?\{([a-z_\\]+)\\?\}/g, (_, name: string) => `{${name.replaceAll('\\', '')}}`);
}
