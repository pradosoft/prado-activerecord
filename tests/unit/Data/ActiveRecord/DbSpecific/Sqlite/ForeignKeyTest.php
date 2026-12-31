<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Sqlite;

use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\TDbConnection;
use Prado\Exceptions\TDbException;

abstract class SqliteRecord extends TActiveRecord
{
	protected static $conn;

	public function getDbConnection()
	{
		if (self::$conn === null) {
			self::$conn = new TDbConnection('sqlite:' . __DIR__ . '/../../sqlite/fk_tests.db');
		}
		return self::$conn;
	}
}

class Album extends SqliteRecord
{
	const TABLE = 'Album';

	public $title;

	public $Tracks = [];
	public $Artists = [];

	public $cover;

	public static $RELATIONS = [
		'Tracks' => [self::HAS_MANY, Track::class],
		'Artists' => [self::MANY_TO_MANY, Artist::class, 'album_artists'],
		'cover' => [self::HAS_ONE, Cover::class]
	];

	public static function finder($class = __CLASS__)
	{
		return parent::finder($class);
	}
}

class Artist extends SqliteRecord
{
	const TABLE = 'Artist';

	public $name;

	public $Albums = [];

	public static $RELATIONS = [
		'Albums' => [self::MANY_TO_MANY, Album::class, 'album_artists']
	];

	public static function finder($class = __CLASS__)
	{
		return parent::finder($class);
	}
}

class Track extends SqliteRecord
{
	const TABLE = 'Track';

	public $id;
	public $song_name;
	public $album_id; //FK -> Album.id

	public $Album;

	public static $RELATIONS = [
		'Album' => [self::BELONGS_TO, Album::class],
	];

	public static function finder($class = __CLASS__)
	{
		return parent::finder($class);
	}
}

class Cover extends SqliteRecord
{
	const TABLE = 'Cover';

	public $album;
	public $content;
}

class ForeignKeyTest extends \PHPUnit\Framework\TestCase
{
	public function test_has_many()
	{
		$albums = Album::finder()->withTracks()->findAll();
		$this->assertEquals(count($albums), 2);

		$this->assertEquals($albums[0]->title, 'Album 1');
		$this->assertEquals($albums[1]->title, 'Album 2');

		$this->assertEquals(count($albums[0]->Artists), 0);
		$this->assertEquals(count($albums[1]->Artists), 0);

		$this->assertEquals(count($albums[0]->Tracks), 3);
		$this->assertEquals(count($albums[1]->Tracks), 2);

		$this->assertEquals($albums[0]->Tracks[0]->song_name, 'Track 1');
		$this->assertEquals($albums[0]->Tracks[1]->song_name, 'Song 2');
		$this->assertEquals($albums[0]->Tracks[2]->song_name, 'Song 3');

		$this->assertEquals($albums[1]->Tracks[0]->song_name, 'Track A');
		$this->assertEquals($albums[1]->Tracks[1]->song_name, 'Track B');
	}

	/**
	 * A chain of with calls that is built and run later keeps its relations to itself (#6).
	 */
	public function test_deferred_chain_does_not_affect_another_finder_call()
	{
		$chain = Album::finder()->withTracks()->withArtists();

		$artists = Artist::finder()->withAlbums()->findAll();
		$this->assertGreaterThan(0, count($artists));
		$this->assertGreaterThan(0, count($artists[0]->Albums));

		$tracks = Track::finder()->findAll();
		$this->assertGreaterThan(0, count($tracks));

		foreach ([1, 2] as $run) {
			$albums = $chain->findAll();
			$this->assertCount(2, $albums);
			$this->assertGreaterThan(0, count($albums[0]->Tracks));
			$this->assertGreaterThan(0, count($albums[0]->Artists));
		}
	}

	public function test_abandoned_chain_does_not_affect_a_later_chain()
	{
		Album::finder()->withTracks()->withArtists();

		$tracks = Track::finder()->withAlbum()->findAll();
		$this->assertGreaterThan(0, count($tracks));
		$this->assertInstanceOf(Album::class, $tracks[0]->Album);
	}

	public function test_chain_can_be_reused_after_a_query_without_results()
	{
		$chain = Album::finder()->withTracks()->withArtists();
		$this->assertSame([], $chain->findAll('title = ?', 'none'));

		$albums = $chain->findAll();
		$this->assertCount(3, $albums[0]->Tracks);
		$this->assertCount(2, $albums[0]->Artists);
	}

	public function test_two_deferred_chains_of_one_class_keep_their_own_relations()
	{
		$first = Album::finder()->withTracks()->withArtists();
		$second = Album::finder()->with_cover()->withArtists();

		$albums = $first->findAll();
		$this->assertCount(3, $albums[0]->Tracks);
		$this->assertCount(2, $albums[0]->Artists);
		$this->assertNull($albums[0]->cover);

		$albums = $second->findAll();
		$this->assertCount(0, $albums[0]->Tracks);
		$this->assertCount(2, $albums[0]->Artists);
		$this->assertInstanceOf(Cover::class, $albums[0]->cover);
	}

	public function test_failed_query_does_not_affect_a_later_chain()
	{
		try {
			Album::finder()->withTracks()->with_cover()->findAll('no_such_column = 1');
			$this->fail('The query must fail.');
		} catch (TDbException $e) {
			$this->assertStringContainsString('no_such_column', $e->getMessage());
		}

		$artists = Artist::finder()->withAlbums()->findAll();
		$this->assertCount(4, $artists);
		$this->assertInstanceOf(Album::class, $artists[0]->Albums[0]);
	}

	public function test_has_one()
	{
		$albums = Album::finder()->with_cover()->findAll();
		$this->assertEquals(count($albums), 2);

		$this->assertEquals($albums[0]->title, 'Album 1');
		$this->assertEquals($albums[1]->title, 'Album 2');

		$this->assertEquals($albums[0]->cover->content, 'lalala');
		$this->assertEquals($albums[1]->cover->content, 'conver content');

		$this->assertEquals(count($albums[0]->Artists), 0);
		$this->assertEquals(count($albums[1]->Artists), 0);

		$this->assertEquals(count($albums[0]->Tracks), 0);
		$this->assertEquals(count($albums[1]->Tracks), 0);
	}

	public function test_belongs_to()
	{
		$track = Track::finder()->withAlbum()->find('id = ?', 1);

		$this->assertEquals($track->id, "1");
		$this->assertEquals($track->song_name, "Track 1");
		$this->assertEquals($track->Album->title, "Album 1");
	}

	public function test_has_many_associate()
	{
		$album = Album::finder()->withArtists()->find('title = ?', 'Album 2');
		$this->assertEquals($album->title, 'Album 2');
		$this->assertEquals(count($album->Artists), 3);

		$this->assertEquals($album->Artists[0]->name, 'Dan');
		$this->assertEquals($album->Artists[1]->name, 'Karl');
		$this->assertEquals($album->Artists[2]->name, 'Tom');
	}

	public function test_multiple_fk()
	{
		$album = Album::finder()->withArtists()->withTracks()->with_cover()->find('title = ?', 'Album 1');

		$this->assertEquals($album->title, 'Album 1');
		$this->assertEquals(count($album->Artists), 2);

		$this->assertEquals($album->Artists[0]->name, 'Dan');
		$this->assertEquals($album->Artists[1]->name, 'Jenny');

		$this->assertEquals($album->Tracks[0]->song_name, 'Track 1');
		$this->assertEquals($album->Tracks[1]->song_name, 'Song 2');
		$this->assertEquals($album->Tracks[2]->song_name, 'Song 3');

		$this->assertEquals($album->cover->content, 'lalala');
	}
}
