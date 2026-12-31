using System.Buffers;
using System.Net;
using System.Net.Http;
using System.Security.Cryptography;
using System.Text.Json;
using System.Text.RegularExpressions;

namespace suitefish.Core;

/// <summary>One software in the store, as sent by fetch.php. Everything but the identifier may be empty.</summary>
internal sealed record StoreEntry(string Ident, string Name, string Description, string Version, string Author, string License)
{
    public string Category { get; init; } = "";
    public string Changelog { get; init; } = "";
    public Uri? Image { get; init; }
    public Uri? Website { get; init; }
    public required Package Package { get; init; }
}

/// <summary>A file to download. Older servers send neither size nor checksum.</summary>
internal sealed record Package(Uri Address, long Size, string Sha256);

/// <summary>The newest version of Suitefish itself, as sent by update.php.</summary>
internal sealed record ClientRelease(string Version, string Changelog, Package? Package);

/// <summary>What a task is doing right now. Fraction is null while the end is not known.</summary>
internal readonly record struct Step(string Key, double? Fraction = null);

/// <summary>Talks to the store server and the update server.</summary>
internal static partial class StoreClient
{
    private const int MaxListBytes = 20 << 20;
    private const int MaxImageBytes = 8 << 20;
    private static readonly TimeSpan AnswerTime = TimeSpan.FromSeconds(30);

    // One client for the whole program. It follows redirects, but never from https to http.
    private static readonly HttpClient Http = Create();

    [GeneratedRegex("^[0-9a-f]{64}$")]
    private static partial Regex Checksum();

    private static HttpClient Create()
    {
        var http = new HttpClient(new SocketsHttpHandler
        {
            AutomaticDecompression = DecompressionMethods.All,
            ConnectTimeout = TimeSpan.FromSeconds(15),
            MaxAutomaticRedirections = 5,
            PooledConnectionLifetime = TimeSpan.FromMinutes(5),
            UseCookies = false,
        })
        {
            Timeout = Timeout.InfiniteTimeSpan, // every request has its own limit
        };
        http.DefaultRequestHeaders.UserAgent.ParseAdd("Suitefish-Windows/" + AppInfo.Version);
        return http;
    }

    /// <summary>All software of a store. Works in the background, because the list can be long.</summary>
    public static Task<List<StoreEntry>> LoadCatalog(string server, string language, CancellationToken cancel) =>
        Task.Run(() => ReadCatalog(server, language, cancel), cancel);

    private static async Task<List<StoreEntry>> ReadCatalog(string server, string language, CancellationToken cancel)
    {
        var entries = new List<StoreEntry>();
        foreach (JsonElement row in await LoadRows(server, "/_api/_windows/fetch.php?lang=" + language, cancel))
        {
            string ident = Text(row, "mod_rname");
            string version = Text(row, "mod_version");
            // The identifier is also the name of a folder in the package.
            if (!SafeName.IsValid(ident))
            {
                continue;
            }
            string name = Text(row, "mod_name");
            Uri address = Address(server, Text(row, "mod_download_url"))
                ?? new Uri(server + "/_store/module/" + Uri.EscapeDataString(ident + "-" + version) + ".zip"); // older servers
            entries.Add(new StoreEntry(ident, name == "" ? ident : name, ModuleFile.PlainText(Text(row, "mod_description")), version,
                Text(row, "mod_author"), Text(row, "mod_license"))
            {
                Category = Text(row, "mod_category"),
                Changelog = Text(row, "mod_changelog"),
                Image = Address(server, Text(row, "mod_image_url")),
                Website = Address(server, Text(row, "mod_website")),
                Package = PackageOf(row, address),
            });
        }
        return entries;
    }

    /// <summary>The newest client on the update server, or null if it does not offer one.</summary>
    public static async Task<ClientRelease?> LoadClientRelease(string server, CancellationToken cancel)
    {
        ClientRelease? newest = null;
        foreach (JsonElement row in await LoadRows(server, "/_api/_windows/update.php", cancel))
        {
            string version = Text(row, "mod_version");
            if (VersionNumber.TryParse(version, out _) && (newest is null || VersionNumber.IsNewer(version, newest.Version)))
            {
                Uri? address = Address(server, Text(row, "mod_download_url"));
                newest = new ClientRelease(version, Text(row, "mod_changelog"), address is null ? null : PackageOf(row, address));
            }
        }
        return newest;
    }

    /// <summary>A picture, or null if there is none that can be used.</summary>
    public static async Task<byte[]?> LoadImage(Uri address, CancellationToken cancel)
    {
        try
        {
            return await LoadBytes(address, MaxImageBytes, cancel);
        }
        catch (UserError)
        {
            return null;
        }
    }

    /// <summary>Downloads a package and checks it against the size and checksum the server announced.</summary>
    public static async Task Download(Package package, string file, IProgress<Step> progress, CancellationToken cancel)
    {
        progress.Report(new Step("op_download_start"));
        using var limit = CancellationTokenSource.CreateLinkedTokenSource(cancel);
        limit.CancelAfter(AnswerTime);
        try
        {
            using HttpResponseMessage answer = await Http.GetAsync(package.Address, HttpCompletionOption.ResponseHeadersRead, limit.Token);
            if (!answer.IsSuccessStatusCode)
            {
                throw new UserError("err_download", "HTTP " + (int)answer.StatusCode);
            }
            long size = answer.Content.Headers.ContentLength ?? package.Size;
            if (package.Size > 0 && size != package.Size)
            {
                throw new UserError("err_checksum");
            }
            FileTools.RequireSpace(size);

            using var hash = IncrementalHash.CreateHash(HashAlgorithmName.SHA256);
            await using Stream from = await answer.Content.ReadAsStreamAsync(limit.Token);
            await using var to = new FileStream(file, FileMode.CreateNew, FileAccess.Write, FileShare.None);
            byte[] buffer = ArrayPool<byte>.Shared.Rent(128 * 1024);
            try
            {
                long done = 0;
                int shown = -1;
                while (true)
                {
                    limit.CancelAfter(AnswerTime); // counts from the last piece that arrived
                    int count = await from.ReadAsync(buffer, limit.Token);
                    if (count == 0)
                    {
                        break;
                    }
                    done += count;
                    if (package.Size > 0 && done > package.Size)
                    {
                        throw new UserError("err_checksum");
                    }
                    hash.AppendData(buffer, 0, count);
                    await to.WriteAsync(buffer.AsMemory(0, count), cancel);
                    int percent = size > 0 ? (int)Math.Min(100, done * 100 / size) : -1;
                    if (percent != shown)
                    {
                        shown = percent;
                        progress.Report(new Step("op_download_start", percent < 0 ? null : percent / 100.0));
                    }
                }
                if ((package.Size > 0 && done != package.Size)
                    || (package.Sha256 != "" && Convert.ToHexString(hash.GetHashAndReset()).ToLowerInvariant() != package.Sha256))
                {
                    throw new UserError("err_checksum");
                }
            }
            finally
            {
                ArrayPool<byte>.Shared.Return(buffer);
            }
        }
        catch (Exception e) when (Reason(e, cancel) is string reason)
        {
            throw new UserError("err_download", reason, e);
        }
    }

    // ---- Requests --------------------------------------------------------------------

    /// <summary>The objects of a JSON answer: a list, or a single object.</summary>
    private static async Task<List<JsonElement>> LoadRows(string server, string path, CancellationToken cancel)
    {
        byte[] json = await LoadBytes(new Uri(server + path), MaxListBytes, cancel);
        try
        {
            using JsonDocument document = JsonDocument.Parse(json);
            JsonElement root = document.RootElement;
            IEnumerable<JsonElement> rows = root.ValueKind switch
            {
                JsonValueKind.Array => root.EnumerateArray(),
                JsonValueKind.Object => [root],
                _ => throw new UserError("err_answer"),
            };
            return rows.Where(row => row.ValueKind == JsonValueKind.Object).Select(row => row.Clone()).ToList();
        }
        catch (JsonException e)
        {
            throw new UserError("err_answer", "", e);
        }
    }

    private static async Task<byte[]> LoadBytes(Uri address, int max, CancellationToken cancel)
    {
        using var limit = CancellationTokenSource.CreateLinkedTokenSource(cancel);
        limit.CancelAfter(AnswerTime);
        try
        {
            using HttpResponseMessage answer = await Http.GetAsync(address, HttpCompletionOption.ResponseHeadersRead, limit.Token);
            if (!answer.IsSuccessStatusCode)
            {
                throw new UserError("err_answer", "HTTP " + (int)answer.StatusCode);
            }
            await using Stream from = await answer.Content.ReadAsStreamAsync(limit.Token);
            using var to = new MemoryStream();
            byte[] buffer = new byte[64 * 1024];
            int count;
            while ((count = await from.ReadAsync(buffer, limit.Token)) > 0)
            {
                if (to.Length + count > max)
                {
                    throw new UserError("err_answer");
                }
                to.Write(buffer, 0, count);
            }
            return to.ToArray();
        }
        catch (InvalidDataException e) // says it is compressed, but is not
        {
            throw new UserError("err_answer", "", e);
        }
        catch (Exception e) when (Reason(e, cancel) is string reason)
        {
            throw new UserError("err_connection", reason, e);
        }
    }

    /// <summary>
    /// Why a request failed, or null if the error is something else. A request that
    /// took too long ends as "canceled", just like one the user has canceled.
    /// </summary>
    private static string? Reason(Exception e, CancellationToken cancel) => e switch
    {
        OperationCanceledException when !cancel.IsCancellationRequested => "timeout",
        HttpRequestException http => http.HttpRequestError == HttpRequestError.Unknown ? http.Message : http.HttpRequestError.ToString(),
        IOException or InvalidDataException => e.Message,
        _ => null,
    };

    // ---- Values ------------------------------------------------------------------------

    /// <summary>A value as text. Some servers send numbers without quotes.</summary>
    private static string Text(JsonElement row, string name)
    {
        try
        {
            return row.TryGetProperty(name, out JsonElement value)
                ? value.ValueKind switch
                {
                    JsonValueKind.String => ModuleFile.Shorten(value.GetString()!.Trim()),
                    JsonValueKind.Number => ModuleFile.Shorten(value.GetRawText()),
                    _ => "",
                }
                : "";
        }
        catch (InvalidOperationException e) // not UTF-8
        {
            throw new UserError("err_answer", "", e);
        }
    }

    private static Package PackageOf(JsonElement row, Uri address)
    {
        string checksum = Text(row, "mod_sha256").ToLowerInvariant();
        long.TryParse(Text(row, "mod_size"), out long size);
        return new Package(address, Math.Max(0, size), Checksum().IsMatch(checksum) ? checksum : "");
    }

    /// <summary>
    /// An address from the answer of a server. Null if it is not http(s), or if a
    /// server with https sends us to an address without it.
    /// </summary>
    private static Uri? Address(string server, string value) =>
        value != "" && Uri.TryCreate(new Uri(server + "/"), value, out Uri? uri)
            && (uri.Scheme == Uri.UriSchemeHttps || (uri.Scheme == Uri.UriSchemeHttp && !server.StartsWith("https:", StringComparison.OrdinalIgnoreCase)))
            ? uri
            : null;
}
