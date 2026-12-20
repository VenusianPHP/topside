#version 450

/* LINEAR_GRADIENT: how far the point lies from the first of the two points toward the second. */

layout(std140, set = 0, binding = 0) uniform Paint {
    vec4 viewport;
    vec4 paint_x;
    vec4 paint_y;
    vec4 color;
    vec4 points;
    vec4 params;
    uvec4 counts;
    vec4 stop_colors[16];
    vec4 stop_offsets[4];
} paint;

layout(location = 0) in vec2 v_paint;
layout(location = 0) out vec4 out_color;

/* The gradient at t, by its spread: 0 pads, 1 repeats, 2 reflects. Stops are premultiplied and in order. */
vec4 ramp(float t) {
    int count = int(paint.counts.x);

    if (count == 0) {
        return vec4(0.0);
    }

    if (paint.params.w > 1.5) {
        t = 1.0 - abs(mod(t, 2.0) - 1.0);
    } else if (paint.params.w > 0.5) {
        t = fract(t);
    } else {
        t = clamp(t, 0.0, 1.0);
    }

    vec4 result = paint.stop_colors[0];

    for (int i = 1; i < count; i++) {
        float from = paint.stop_offsets[(i - 1) / 4][(i - 1) % 4];
        float to = paint.stop_offsets[i / 4][i % 4];
        float along = (to > from) ? clamp((t - from) / (to - from), 0.0, 1.0) : step(to, t);
        result = mix(result, paint.stop_colors[i], along);
    }

    return result;
}

void main() {
    vec2 line = paint.points.zw - paint.points.xy;
    float length_squared = dot(line, line);
    float t = (length_squared > 0.0) ? dot(v_paint - paint.points.xy, line) / length_squared : 0.0;

    out_color = ramp(t) * paint.params.z;
}
