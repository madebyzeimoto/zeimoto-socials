<?php
// ==========================================================
// Tests :: Socials Contracts
// ==========================================================
//
// Exercises saved social profiles, bundled icons, and public integration.
//
// ==========================================================

declare(strict_types=1);

namespace Zeimoto\Socials\Tests;

use Composer\InstalledVersions;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Data\Json;
use Kirby\Data\Yaml;
use Kirby\Toolkit\I18n;

final class ContractTest extends PluginTestCase
{
  public function testEmptyConfigurationRendersNothing(): void
  {
    $app = $this->app();
    self::assertCount(0, $app->collection("socials"));
    self::assertSame("", trim(snippet("components/socials", ["kirby" => $app, "site" => $app->site()], true)));
  }

  public function testPlatformUrlsAndBundledIcons(): void
  {
    $platforms = Yaml::decode(file_get_contents(dirname(__DIR__) . "/blueprints/fields/socials/platform.yml"))["options"];
    $rows = array_map(static fn(string $platform): array => ["platform" => $platform, "username" => "@example"], array_keys($platforms));
    $app = $this->app(site: ["content" => ["socials" => Yaml::encode($rows)]]);
    $profiles = $app->collection("socials");
    self::assertCount(count($platforms), $profiles);
    foreach ($profiles as $profile) {
      self::assertSame("example", $profile->username());
      self::assertNotFalse(filter_var($profile->url(), FILTER_VALIDATE_URL));
      $path = dirname(__DIR__) . "/assets/icons/" . $profile->platform() . ".svg";
      self::assertSame(is_file($path) ? file_get_contents($path) : "", $profile->icon());
    }
    $byPlatform = [];
    foreach ($profiles as $profile) {
      $byPlatform[$profile->platform()] = $profile;
    }
    self::assertSame("https://github.com/example", $byPlatform["github"]->url());
    self::assertSame("GitHub", $byPlatform["github"]->name());
    self::assertSame("https://threads.net/@example", $byPlatform["threads"]->url());
    self::assertSame("https://example.substack.com", $byPlatform["substack"]->url());
    self::assertSame("https://medium.com/@example", $byPlatform["medium"]->url());
    self::assertSame("https://mastodon.social/@example", $byPlatform["mastodon"]->url());
    self::assertSame("https://wa.me/example", $byPlatform["whatsapp"]->url());
  }

  public function testSpecialCasesAndInvalidEntries(): void
  {
    $app = $this->app(site: ["content" => ["socials" => Yaml::encode([
      ["platform" => "mastodon", "username" => "@alice@example.social"],
      ["platform" => "github", "username" => " a/b "],
      ["platform" => "github", "username" => " @ "],
      ["platform" => "unknown", "username" => "alice"],
      ["platform" => "substack", "username" => "bad/name"],
      ["platform" => "mastodon", "username" => "alice@bad/host"],
    ])]]);
    $profiles = $app->collection("socials");
    self::assertCount(2, $profiles);
    self::assertSame("https://example.social/@alice", $profiles->first()->url());
    self::assertSame("https://github.com/a%2Fb", $profiles->last()->url());
  }

  public function testUploadedIconOverridesDefaultAndSnippetPreservesHooks(): void
  {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><title>Custom</title></svg>';
    $app = $this->app(site: ["content" => ["socials" => Yaml::encode([
      ["platform" => "github", "username" => "example", "icon" => "custom.svg"],
    ])]]);
    file_put_contents($app->site()->root() . "/custom.svg", $svg);
    $app->site()->files()->add(new File(["filename" => "custom.svg", "parent" => $app->site()]));
    self::assertSame($svg, $app->collection("socials")->first()->icon());
    $markup = snippet("components/socials", ["kirby" => $app, "site" => $app->site()], true);
    self::assertStringContainsString('class="mds-socials-button"', $markup);
    self::assertStringContainsString('href="https://github.com/example"', $markup);
    self::assertStringContainsString('title="Follow us on GitHub"', $markup);
    self::assertStringContainsString($svg, $markup);
  }

  public function testComputeConsumesPluginCollection(): void
  {
    // Composer records where it installed the development dependency, in the
    // kit and in a standalone checkout alike.
    $computePlugin = InstalledVersions::isInstalled("zeimoto/compute") ? InstalledVersions::getInstallPath("zeimoto/compute") : null;
    if ($computePlugin === null || !is_dir($computePlugin)) {
      throw new \RuntimeException("Missing development dependency: zeimoto/compute");
    }
    symlink(realpath($computePlugin), $this->directory . "/plugins/zeimoto-compute");
    $app = $this->app(site: ["content" => ["socials" => Yaml::encode([
      ["platform" => "x", "username" => "@example"],
    ])]]);
    $page = new Page(["slug" => "home"]);
    self::assertSame(["https://x.com/example"], compute($page)->sameAs());
    self::assertSame("@example", compute($page)->twitterHandle());
  }

  public function testBlueprintTextUsesTranslationKeys(): void
  {
    $app = $this->app();
    $core = Json::read($app->root("i18n:translations") . "/en.json");
    $properties = ["label", "title", "name", "help", "placeholder", "empty", "text"];
    // Children of these keys are names chosen by the blueprint, not properties.
    $names = ["fields", "tabs", "columns", "sections", "fieldsets", "options"];
    $problems = [];
    $check = function (string $file, string $key, mixed $value, bool $toggle = false) use (&$check, &$problems, $core): void {
      // A toggle's text is a list of two values, each translated separately.
      if ($key === "text" && is_array($value) && array_is_list($value)) {
        foreach ($value as $item) {
          $check($file, $key, $item, true);
        }
        return;
      }
      $text = is_array($value) && array_keys($value) === ["*"] ? $value["*"] : $value;
      // Kirby's words for a state can read wrongly beside the plugin's, such as
      // German "Gesperrt" for disabled, so the plugin owns both toggle words.
      if ($toggle && is_string($text) && array_key_exists($text, $core)) {
        $problems[] = $file . ": " . $key . " " . json_encode($value) . " is a Kirby core key";
        return;
      }
      if (!is_string($text) || I18n::translate($text, null, "en") === null) {
        $problems[] = $file . ": " . $key . " " . json_encode($value);
      }
    };
    $walk = function (array $data, string $file, bool $named = false) use (&$walk, $check, $properties, $names): void {
      foreach ($data as $key => $value) {
        if (!$named && in_array($key, $properties, true) && $value !== false) {
          $check($file, $key, $value);
          continue;
        }
        if (is_array($value)) {
          $walk($value, $file, !$named && in_array($key, $names, true));
        }
      }
    };
    $root = dirname(__DIR__) . "/blueprints";
    $files = 0;
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
      if ($file->getExtension() === "yml") {
        $walk(Yaml::read($file->getPathname()), substr($file->getPathname(), strlen($root) + 1));
        $files++;
      }
    }

    self::assertGreaterThan(0, $files);
    self::assertSame([], $problems);
  }
}
