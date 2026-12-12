package id.tsa.hris

import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class SwipeActionTest {

    @Test
    fun releasingPastSixtyPercentCompletesEvenWhenTheFingerHasStopped() {
        assertTrue(SwipeAction.completes(0.6f, 0f))
        assertTrue(SwipeAction.completes(0.95f, -200f))
    }

    @Test
    fun aShortSlowSlideSpringsBack() {
        assertFalse(SwipeAction.completes(0.5f, 300f))
        assertFalse(SwipeAction.completes(0.1f, 0f))
    }

    @Test
    fun aQuickFlickToTheRightCompletesFromAQuarterOfTheTrack() {
        assertTrue(SwipeAction.completes(0.3f, 1200f))
        assertFalse(SwipeAction.completes(0.2f, 1200f))
        assertFalse(SwipeAction.completes(0.4f, -1500f))
    }
}
